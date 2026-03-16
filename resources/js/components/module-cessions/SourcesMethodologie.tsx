import { cn } from '@/lib/utils';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import { Info } from 'lucide-react';

interface Props {
    className?: string;
}

export default function SourcesMethodologie({ className }: Props) {
    return (
        <div className={cn('rounded-lg border bg-muted/40 p-4', className)}>
            <div className="flex items-center gap-2 mb-3">
                <Info className="h-4 w-4 text-muted-foreground shrink-0" />
                <h3 className="text-sm font-semibold">Sources &amp; Méthodologie</h3>
            </div>
            <Accordion type="multiple" className="space-y-1">
                <AccordionItem value="bodacc-a" className="border rounded-md bg-background px-3">
                    <AccordionTrigger className="text-sm font-medium py-2.5 hover:no-underline">
                        BODACC A : Cessions de fonds
                    </AccordionTrigger>
                    <AccordionContent className="text-sm text-muted-foreground pb-3">
                        Une cession de fonds publiée au BODACC A signifie qu'un acte notarié ou judiciaire a été
                        enregistré pour la vente de tout ou partie d'un fonds de commerce. Ces cessions incluent
                        les ventes amiables et les plans de cession judiciaires. Elles ne comprennent pas les
                        cessions de titres (vente de parts sociales), qui ne nécessitent pas de publication au
                        BODACC.
                    </AccordionContent>
                </AccordionItem>

                <AccordionItem value="bodacc-b" className="border rounded-md bg-background px-3">
                    <AccordionTrigger className="text-sm font-medium py-2.5 hover:no-underline">
                        BODACC B : Modifications &amp; Radiations
                    </AccordionTrigger>
                    <AccordionContent className="text-sm text-muted-foreground pb-3">
                        Un changement de dirigeant (BODACC B modifications) peut signaler une transmission
                        d'entreprise en cours, un départ à la retraite ou une restructuration. C'est un signal
                        indirect, non confirmé. Une radiation (BODACC B radiations) indique la cessation
                        définitive d'activité — à distinguer d'une cession.
                    </AccordionContent>
                </AccordionItem>

                <AccordionItem value="croisement" className="border rounded-md bg-background px-3">
                    <AccordionTrigger className="text-sm font-medium py-2.5 hover:no-underline">
                        Croisement avec le Module Reprise
                    </AccordionTrigger>
                    <AccordionContent className="text-sm text-muted-foreground pb-3">
                        Certaines entreprises apparaissent dans les deux modules : elles ont fait l'objet d'une
                        procédure collective (détectée via BODACC procédures) ET d'une cession de fonds. Ce
                        croisement, réalisé via le SIREN, identifie les reprises judiciaires probables.
                        L'estimation reste indicative car les délais entre procédure et cession peuvent dépasser
                        l'année civile.
                    </AccordionContent>
                </AccordionItem>

                <AccordionItem value="limites" className="border rounded-md bg-background px-3">
                    <AccordionTrigger className="text-sm font-medium py-2.5 hover:no-underline">
                        Ce que nous ne pouvons pas mesurer
                    </AccordionTrigger>
                    <AccordionContent className="text-sm text-muted-foreground pb-3">
                        Les cessions amiables de titres (vente de parts SAS/SARL sans publication BODACC), les
                        transmissions familiales non publiées, et les cessions sous seuil de publication légale
                        ne sont pas visibles dans nos données. Le volume réel de cessions en France est donc
                        supérieur aux chiffres présentés ici.
                    </AccordionContent>
                </AccordionItem>
            </Accordion>
        </div>
    );
}
