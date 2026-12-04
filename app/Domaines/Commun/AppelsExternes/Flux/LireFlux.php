<?php

namespace App\Domaines\Commun\AppelsExternes\Flux;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Carbon\CarbonImmutable;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use SimpleXMLElement;
use Throwable;

/**
 * Lit un flux RSS ou Atom par la porte (ADR-017) : une requête GET sur l'adresse complète du
 * flux, puis ses entrées sous une forme commune.
 */
final class LireFlux extends Request
{
    public const SERVICE = 'flux';

    private const TYPES = ['application/rss+xml', 'application/atom+xml', 'application/xml', 'text/xml'];

    private const ATOM = 'http://www.w3.org/2005/Atom';

    private const DUBLIN_CORE = 'http://purl.org/dc/elements/1.1/';

    protected Method $method = Method::GET;

    public function __construct(private readonly string $adresse) {}

    /**
     * Les entrées du flux, dans l'ordre du flux. Une entrée sans titre ni lien est comptée dans
     * `$illisibles`, sans être rendue : l'appelant le reçoit toujours, il ne peut pas l'omettre. L'identifiant est le `guid` (RSS) ou l'`id` (Atom), à
     * défaut le lien, à défaut le titre.
     *
     * @param  int  $illisibles  rendu : nombre d'entrées écartées
     * @return list<array{id: string, lien: string|null, titre: string|null, resume: string|null, publie_le: CarbonImmutable|null}>
     *
     * @throws EchecAppelExterne
     * @throws FluxIllisible
     */
    public static function entrees(Porte $porte, string $adresse, int &$illisibles): array
    {
        $corps = $porte->lireTexte(self::SERVICE, new FluxConnecteur, new self($adresse), self::TYPES, []);
        $document = $corps === null ? false : self::lire($corps);

        if ($document === false) {
            throw new FluxIllisible("flux illisible : {$adresse}");
        }

        $illisibles = 0;
        $entrees = [];

        foreach (self::noeuds($document, $adresse) as $noeud) {
            $entree = $document->getName() === 'rss' ? self::entreeRss($noeud) : self::entreeAtom($noeud);

            if ($entree === null) {
                $illisibles++;

                continue;
            }

            $entrees[] = $entree;
        }

        return $entrees;
    }

    /**
     * Le corps tel quel ; seulement s'il est refusé, une esperluette isolée (`AT&T`) s'échappe et la
     * lecture se refait. L'échappement ne distingue pas les CDATA : un flux refusé les relit avec
     * `&` devenu `&amp;`.
     */
    private static function lire(string $corps): SimpleXMLElement|false
    {
        $options = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
        $document = simplexml_load_string($corps, SimpleXMLElement::class, $options);

        if ($document !== false) {
            return $document;
        }

        $repare = preg_replace('/&(?![a-zA-Z0-9#]{1,10};)/', '&amp;', $corps);

        return $repare === null ? false : simplexml_load_string($repare, SimpleXMLElement::class, $options);
    }

    public function resolveEndpoint(): string
    {
        return $this->adresse;
    }

    /**
     * @return iterable<SimpleXMLElement>
     *
     * @throws FluxIllisible
     */
    private static function noeuds(SimpleXMLElement $document, string $adresse): iterable
    {
        if ($document->getName() === 'rss' && isset($document->channel)) {
            return $document->channel->item;
        }

        if ($document->getName() === 'feed' && in_array(self::ATOM, $document->getNamespaces(), true)) {
            return $document->children(self::ATOM)->entry;
        }

        throw new FluxIllisible("ni RSS ni Atom : {$adresse}");
    }

    /**
     * @return array{id: string, lien: string|null, titre: string|null, resume: string|null, publie_le: CarbonImmutable|null}|null
     */
    private static function entreeRss(SimpleXMLElement $item): ?array
    {
        return self::entree(
            guid: self::texte($item->guid),
            lien: self::texte($item->link),
            titre: self::nettoyer(self::texte($item->title)),
            resume: self::resume($item->description),
            date: self::texte($item->pubDate) ?? self::texte($item->children(self::DUBLIN_CORE)->date),
        );
    }

    /**
     * @return array{id: string, lien: string|null, titre: string|null, resume: string|null, publie_le: CarbonImmutable|null}|null
     */
    private static function entreeAtom(SimpleXMLElement $noeud): ?array
    {
        $entree = $noeud->children(self::ATOM);
        $lien = null;

        foreach ($entree->link as $candidat) {
            // `attributes()` : sous `children($espace)`, `$candidat['href']` cherche l'attribut dans cet espace.
            $attributs = $candidat->attributes();
            $relation = (string) $attributs['rel'];

            if ($relation === '' || $relation === 'alternate') {
                $lien = self::texte($attributs['href']);

                break;
            }
        }

        return self::entree(
            guid: self::texte($entree->id),
            lien: $lien,
            titre: self::nettoyer(self::texte($entree->title)),
            resume: self::resume($entree->summary) ?? self::resume($entree->content),
            date: self::texte($entree->published) ?? self::texte($entree->updated),
        );
    }

    /**
     * @return array{id: string, lien: string|null, titre: string|null, resume: string|null, publie_le: CarbonImmutable|null}|null
     */
    private static function entree(?string $guid, ?string $lien, ?string $titre, ?string $resume, ?string $date): ?array
    {
        if ($titre === null && $lien === null) {
            return null;
        }

        return [
            'id' => $guid ?? $lien ?? (string) $titre,
            'lien' => $lien,
            'titre' => $titre,
            'resume' => $resume,
            'publie_le' => self::date($date),
        ];
    }

    private static function texte(?SimpleXMLElement $element): ?string
    {
        $texte = $element === null ? '' : trim((string) $element);

        return $texte === '' ? null : $texte;
    }

    /**
     * Texte sans balises ni entités : un résumé de flux est du HTML échappé, ou du XHTML en enfant.
     */
    private static function resume(SimpleXMLElement $element): ?string
    {
        // Élément absent : SimpleXML rend un élément sans nom, que le DOM refuse.
        if ($element->getName() === '') {
            return null;
        }

        // Le texte du nœud : le HTML échappé ou en CDATA d'un RSS, le contenu d'un XHTML sans ses balises.
        $brut = (string) dom_import_simplexml($element)->textContent;

        return self::nettoyer($brut);
    }

    /**
     * Texte sans balises ni entités, sur une seule ligne : un titre de flux peut porter du HTML.
     */
    private static function nettoyer(?string $texte): ?string
    {
        if ($texte === null) {
            return null;
        }

        $texte = html_entity_decode(strip_tags($texte), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texte = trim((string) preg_replace('/\s+/u', ' ', $texte));

        return $texte === '' ? null : $texte;
    }

    private static function date(?string $texte): ?CarbonImmutable
    {
        if ($texte === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($texte)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
