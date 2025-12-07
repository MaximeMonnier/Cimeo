import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import BodaccAnnouncementDisplay from '@/components/BodaccAnnouncementDisplay';
import { AlertTriangle, Calendar, FileText } from 'lucide-react';
import React from 'react';
import type { BodaccAnnouncement } from '@/types';

interface AnnouncementsListProps {
    annonces: BodaccAnnouncement[];
}

export function AnnouncementsList({ annonces }: AnnouncementsListProps) {
    const formatDate = (dateString: string | null): string => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    };

    if (!annonces || annonces.length === 0) {
        return (
            <div className="rounded-lg border border-dashed bg-muted/50 p-8 text-center">
                <FileText className="mx-auto mb-2 h-8 w-8 text-muted-foreground" />
                <p className="text-sm text-muted-foreground">
                    Aucune annonce BODACC pour cette entreprise
                </p>
            </div>
        );
    }

    return (
        <div className="rounded-lg border bg-card p-6 shadow-sm">
            <div className="mb-4 flex items-center gap-2">
                <FileText className="h-5 w-5 text-primary" />
                <h3 className="text-xl font-semibold">Annonces BODACC</h3>
                <span className="rounded-full bg-primary/10 px-3 py-1 text-sm font-medium text-primary">
                    {annonces.length}
                </span>
            </div>
            <Accordion type="single" collapsible className="w-full">
                {annonces.map((annonce, index) => (
                    <AccordionItem key={annonce.id} value={`item-${index}`}>
                        <AccordionTrigger className="hover:no-underline">
                            <div className="flex w-full items-center justify-between pr-4 text-left">
                                <div className="flex items-center gap-3">
                                    <div
                                        className={`flex h-10 w-10 items-center justify-center rounded-full ${
                                            annonce.is_collective_procedure
                                                ? 'bg-destructive/10'
                                                : 'bg-primary/10'
                                        }`}
                                    >
                                        <span
                                            className={`font-semibold ${
                                                annonce.is_collective_procedure
                                                    ? 'text-destructive'
                                                    : 'text-primary'
                                            }`}
                                        >
                                            {index + 1}
                                        </span>
                                    </div>
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <h4 className="font-medium">
                                                {annonce.title ||
                                                    'Annonce BODACC'}
                                            </h4>
                                            {annonce.is_collective_procedure && (
                                                <span className="inline-flex items-center gap-1 rounded-md border border-destructive/20 bg-destructive/10 px-2 py-0.5 text-xs font-medium text-destructive">
                                                    <AlertTriangle className="h-3 w-3" />
                                                    Procédure
                                                </span>
                                            )}
                                        </div>
                                        {annonce.date && (
                                            <div className="flex items-center gap-1 text-sm text-muted-foreground">
                                                <Calendar className="h-3 w-3" />
                                                {formatDate(annonce.date)}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </AccordionTrigger>
                        <AccordionContent>
                            <div className="pt-2 pl-[52px]">
                                <BodaccAnnouncementDisplay
                                    annonce={annonce}
                                    index={index}
                                />
                            </div>
                        </AccordionContent>
                    </AccordionItem>
                ))}
            </Accordion>
        </div>
    );
}
