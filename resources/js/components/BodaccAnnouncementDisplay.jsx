import {
    AlertTriangle,
    Users,
    Building2,
    FileText,
    MapPin,
    User,
    Shield,
} from 'lucide-react';

/**
 * Composant pour afficher une annonce BODACC de manière structurée et lisible
 */
function BodaccAnnouncementDisplay({ annonce, index }) {
    // Parser les données si elles sont en JSON
    const parsedData = parseAnnouncementData(annonce.content);

    const formatDate = (dateString) => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    };

    return (
        <div className="space-y-4">
            {/* Affichage des personnes si parsées */}
            {parsedData.persons && parsedData.persons.length > 0 && (
                <div className="space-y-3">
                    <h5 className="font-semibold text-sm flex items-center gap-2">
                        <Users className="h-4 w-4" />
                        Entités
                    </h5>
                    <div className="space-y-3 pl-6">
                        {parsedData.persons.map((person, idx) => (
                            <div
                                key={idx}
                                className="rounded-lg border border-muted-foreground/20 bg-muted/30 p-3 space-y-2"
                            >
                                {/* Type et dénomination */}
                                <div className="flex items-start gap-2">
                                    {person.type === 'Personne morale' ? (
                                        <Building2 className="h-4 w-4 mt-0.5 text-primary" />
                                    ) : (
                                        <User className="h-4 w-4 mt-0.5 text-primary" />
                                    )}
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            {person.type}
                                        </p>
                                        <p className="font-medium text-sm">
                                            {person.denomination}
                                        </p>
                                    </div>
                                </div>

                                {/* Rôle si présent */}
                                {person.role && (
                                    <div className="flex items-center gap-2 text-sm border-t border-muted-foreground/10 pt-2">
                                        <Shield className="h-3 w-3 text-muted-foreground" />
                                        <span className="text-muted-foreground">
                                            Rôle : <span className="font-medium text-foreground">{person.role}</span>
                                        </span>
                                    </div>
                                )}

                                {/* Adresse si présente */}
                                {person.address && (
                                    <div className="flex items-start gap-2 text-sm border-t border-muted-foreground/10 pt-2">
                                        <MapPin className="h-3 w-3 mt-0.5 text-muted-foreground" />
                                        <span className="text-muted-foreground">
                                            {person.address}
                                        </span>
                                    </div>
                                )}

                                {/* Immatriculation si présente */}
                                {person.registration && (
                                    <div className="text-sm border-t border-muted-foreground/10 pt-2">
                                        <p className="text-xs text-muted-foreground mb-1">
                                            Immatriculation
                                        </p>
                                        <p className="font-mono text-xs bg-muted/50 px-2 py-1 rounded">
                                            {person.registration}
                                        </p>
                                    </div>
                                )}

                                {/* Activité si présente (pour PM) */}
                                {person.activity && (
                                    <div className="text-sm border-t border-muted-foreground/10 pt-2">
                                        <p className="text-xs text-muted-foreground mb-1">
                                            Activité
                                        </p>
                                        <p className="text-sm">{person.activity}</p>
                                    </div>
                                )}

                                {/* Forme juridique si présente (pour PM) */}
                                {person.legal_form && (
                                    <div className="text-sm border-t border-muted-foreground/10 pt-2">
                                        <p className="text-xs text-muted-foreground mb-1">
                                            Forme juridique
                                        </p>
                                        <p className="text-sm">{person.legal_form}</p>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* Affichage de l'administration (liquidateurs, syndics, etc.) */}
            {parsedData.administration && parsedData.administration.length > 0 && (
                <div className="space-y-3">
                    <h5 className="font-semibold text-sm flex items-center gap-2">
                        <Shield className="h-4 w-4" />
                        Administration
                    </h5>
                    <div className="space-y-2 pl-6">
                        {parsedData.administration.map((admin, idx) => (
                            <div
                                key={idx}
                                className="flex items-center gap-3 rounded-lg border border-orange-200 bg-orange-50 p-3 dark:border-orange-900/30 dark:bg-orange-950/20"
                            >
                                <AlertTriangle className="h-4 w-4 text-orange-600 dark:text-orange-400 flex-shrink-0" />
                                <div>
                                    <p className="text-xs text-orange-600 dark:text-orange-400">
                                        {admin.role}
                                    </p>
                                    <p className="font-medium text-sm text-foreground">
                                        {admin.name}
                                    </p>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* Contenu brut si pas de données structurées */}
            {(!parsedData.persons || parsedData.persons.length === 0) &&
                (!parsedData.administration || parsedData.administration.length === 0) &&
                annonce.content && (
                    <div className="rounded-lg bg-muted/50 p-4">
                        <p className="text-xs text-muted-foreground mb-2">Contenu</p>
                        <div className="text-sm leading-relaxed">
                            {formatContentDisplay(annonce.content)}
                        </div>
                    </div>
                )}

            {/* Métadonnées */}
            <div className="flex flex-wrap gap-2 border-t pt-3">
                {annonce.category && (
                    <div
                        className={`inline-flex items-center gap-1 rounded-md border px-3 py-1.5 text-xs font-medium ${
                            annonce.category === 'liquidation'
                                ? 'bg-destructive/10 text-destructive border-destructive/20'
                                : annonce.category === 'judicial_recovery'
                                  ? 'bg-orange-500/10 text-orange-500 border-orange-500/20'
                                  : annonce.category === 'safeguard'
                                    ? 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20'
                                    : 'bg-gray-500/10 text-gray-500 border-gray-500/20'
                        }`}
                    >
                        <AlertTriangle className="h-3 w-3" />
                        Catégorie: {formatCategory(annonce.category)}
                    </div>
                )}
                {annonce.title && (
                    <div className="inline-flex items-center gap-1 rounded-md bg-secondary px-3 py-1.5 text-xs font-medium">
                        <FileText className="h-3 w-3" />
                        Type: {annonce.title}
                    </div>
                )}
            </div>
        </div>
    );
}

/**
 * Parser les données de contenu d'une annonce BODACC
 */
function parseAnnouncementData(content) {
    const result = {
        persons: [],
        administration: [],
        type: 'unknown',
    };

    if (!content) {
        return result;
    }

    try {
        // Essayer de parser comme JSON
        const jsonMatch = content.match(/\{[\s\S]*\}/);
        if (jsonMatch) {
            const jsonData = JSON.parse(jsonMatch[0]);

            // Extraire les personnes
            if (jsonData.personne) {
                const persons = Array.isArray(jsonData.personne)
                    ? jsonData.personne
                    : [jsonData.personne];

                result.persons = persons.map((person) => formatPerson(person));
            } else if (jsonData.personnes) {
                const persons = Array.isArray(jsonData.personnes)
                    ? jsonData.personnes
                    : [jsonData.personnes];

                result.persons = persons.map((person) => formatPerson(person));
            } else if (jsonData.listepersonnes) {
                const persons = Array.isArray(jsonData.listepersonnes)
                    ? jsonData.listepersonnes
                    : [jsonData.listepersonnes];

                result.persons = persons.map((person) => formatPerson(person));
            }

            // Extraire l'administration
            if (jsonData.administration) {
                const adminText = jsonData.administration;
                if (typeof adminText === 'string') {
                    result.administration = parseAdministrationText(adminText);
                } else if (Array.isArray(adminText)) {
                    result.administration = adminText;
                }
            }

            result.type = 'json';
        }
    } catch (error) {
        // Continuer avec le texte brut si JSON invalide
    }

    return result;
}

/**
 * Formater une personne
 */
function formatPerson(person) {
    if (!person) return null;

    const type = (person.typePersonne || '').toLowerCase();
    const isPM = type === 'pm' || type === 'personne morale';

    const formatted = {
        type: isPM ? 'Personne morale' : 'Personne physique',
        denomination: person.denomination || person.nomPrenomPP || 'N/A',
        role: person.qualite || person.fonction || null,
    };

    // Formater l'adresse
    const siege = person.adresseSiegeSocial || person.adresse;
    if (siege && typeof siege === 'object') {
        const parts = [
            siege.numeroVoie,
            siege.typeVoie,
            siege.nomVoie,
            siege.codePostal,
            siege.ville,
        ].filter(Boolean);

        if (parts.length > 0) {
            formatted.address = parts.join(' ');
        }
    } else if (typeof siege === 'string') {
        formatted.address = siege;
    }

    // Formater l'immatriculation
    const numImmat = person.numeroImmatriculation;
    if (numImmat && typeof numImmat === 'object') {
        const numero = numImmat.numeroIdentification || '';
        const code = numImmat.codeRCS || 'RCS';
        const greffe = numImmat.nomGreffeImmat || '';
        formatted.registration = `${numero} (${code} - ${greffe})`;
    } else if (typeof numImmat === 'string') {
        formatted.registration = numImmat;
    }

    if (isPM) {
        formatted.activity = person.activite || null;
        formatted.legal_form = person.formeJuridique || null;
    }

    return formatted;
}

/**
 * Parser le texte d'administration
 */
function parseAdministrationText(text) {
    const result = [];
    const lines = text.split('\n');

    for (const line of lines) {
        const trimmed = line.trim();
        if (trimmed && trimmed !== '|') {
            if (trimmed.includes(':')) {
                const [role, name] = trimmed.split(':').map((s) => s.trim());
                result.push({
                    role: role.charAt(0).toUpperCase() + role.slice(1),
                    name: name,
                });
            } else {
                result.push({
                    role: 'Administrateur',
                    name: trimmed,
                });
            }
        }
    }

    return result;
}

/**
 * Formater le nom de la catégorie
 */
function formatCategory(category) {
    const map = {
        liquidation: 'Liquidation',
        judicial_recovery: 'Redressement',
        safeguard: 'Sauvegarde',
        other: 'Autre',
    };

    return map[category] || category;
}

/**
 * Formater le contenu pour l'affichage (enlever le JSON et afficher le texte lisible)
 */
function formatContentDisplay(content) {
    if (!content) return null;

    try {
        // Si c'est du JSON, essayer de l'extraire et de ne garder que les infos importantes
        const jsonMatch = content.match(/\{[\s\S]*\}/);
        if (jsonMatch) {
            const jsonData = JSON.parse(jsonMatch[0]);
            const textParts = [];

            // Extraire le texte avant le JSON
            const textBefore = content.substring(0, content.indexOf(jsonMatch[0])).trim();
            if (textBefore) {
                textParts.push(textBefore);
            }

            // Extraire les informations importantes du JSON de manière lisible
            if (jsonData.jugement) {
                const jugement = jsonData.jugement;
                if (jugement.famille) textParts.push(`Type: ${jugement.famille}`);
                if (jugement.nature) textParts.push(`Nature: ${jugement.nature}`);
                if (jugement.date) textParts.push(`Date: ${jugement.date}`);
                if (jugement.complementJugement) textParts.push(jugement.complementJugement);
            }

            if (jsonData.famille) textParts.push(`Famille: ${jsonData.famille}`);
            if (jsonData.nature) textParts.push(`Nature: ${jsonData.nature}`);
            if (jsonData.date) textParts.push(`Date: ${jsonData.date}`);

            // Extraire le texte après le JSON
            const textAfter = content.substring(content.indexOf(jsonMatch[0]) + jsonMatch[0].length).trim();
            if (textAfter) {
                textParts.push(textAfter);
            }

            return textParts.length > 0 ? (
                <div className="space-y-2">
                    {textParts.map((part, idx) => (
                        <p key={idx} className="text-sm">{part}</p>
                    ))}
                </div>
            ) : content;
        }

        // Pas de JSON, afficher le texte normalement
        return <p className="whitespace-pre-line">{content}</p>;
    } catch (error) {
        // En cas d'erreur, afficher le texte brut sans le JSON
        const textWithoutJson = content.replace(/\{[\s\S]*\}/, '').trim();
        return <p className="whitespace-pre-line">{textWithoutJson || content}</p>;
    }
}

export default BodaccAnnouncementDisplay;
