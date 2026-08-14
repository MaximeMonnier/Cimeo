import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import type { PaginationState } from '@/hooks/use-paginated-fetch';
import { cn } from '@/lib/utils';
import React from 'react';

interface CompanyPaginationProps {
    pagination: PaginationState;
    onPageChange: (page: number) => void;
    searchQuery?: string;
    /** Nom (singulier) de l'élément paginé. Défaut : 'résultat' si recherche active, sinon 'entreprise'. */
    itemNoun?: string;
    /**
     * Remplace la phrase « Affichage de la page X sur Y (N …) » par un compteur maison, quand la page
     * a des précisions à donner que cette phrase ne porte pas (catégories incluses, avertissements…).
     * Fourni → le compteur reste affiché même sur une seule page (seule la navigation disparaît).
     */
    summary?: React.ReactNode;
    /** Neutralise la navigation pendant un chargement — évite d'empiler les requêtes en cliquant vite. */
    disabled?: boolean;
    /** Classes sur la navigation elle-même (alignement…). Défaut : centrée sur la largeur restante. */
    className?: string;
}

// Fonction pour générer les numéros de page à afficher
const generatePageNumbers = (
    currentPage: number,
    lastPage: number,
): Array<number | string> => {
    const pages: Array<number | string> = [];
    const delta = 2;

    pages.push(1);

    let start = Math.max(2, currentPage - delta);
    let end = Math.min(lastPage - 1, currentPage + delta);

    if (currentPage <= delta + 2) {
        end = Math.min(lastPage - 1, delta * 2 + 2);
    }

    if (currentPage >= lastPage - delta - 1) {
        start = Math.max(2, lastPage - delta * 2 - 1);
    }

    if (start > 2) {
        pages.push('ellipsis-start');
    }

    for (let i = start; i <= end; i++) {
        pages.push(i);
    }

    if (end < lastPage - 1) {
        pages.push('ellipsis-end');
    }

    if (lastPage > 1) {
        pages.push(lastPage);
    }

    return pages;
};

export function CompanyPagination({
    pagination,
    onPageChange,
    searchQuery,
    itemNoun,
    summary,
    disabled = false,
    className,
}: CompanyPaginationProps) {
    // Sans compteur maison, une page unique n'a rien à afficher (comportement historique).
    // Avec, le compteur reste utile même seul : seule la navigation est masquée.
    if (pagination.lastPage <= 1 && !summary) {
        return null;
    }

    const noun = itemNoun ?? (searchQuery ? 'résultat' : 'entreprise');

    const goTo = (page: number) => {
        if (disabled) return;
        onPageChange(page);
    };

    return (
        <div className="flex flex-col items-center gap-4 sm:flex-row sm:justify-between">
            {summary ?? (
                <p className="text-sm text-muted-foreground">
                    Affichage de la page {pagination.currentPage} sur{' '}
                    {pagination.lastPage} ({pagination.total} {noun}
                    {pagination.total > 1 ? 's' : ''} au total)
                </p>
            )}

            <Pagination
                className={cn(
                    pagination.lastPage <= 1 && 'hidden',
                    disabled && 'pointer-events-none opacity-50',
                    className,
                )}
            >
                <PaginationContent>
                    <PaginationItem>
                        <PaginationPrevious
                            onClick={(e) => {
                                e.preventDefault();
                                if (pagination.currentPage > 1) {
                                    goTo(pagination.currentPage - 1);
                                }
                            }}
                            className={
                                pagination.currentPage === 1
                                    ? 'pointer-events-none opacity-50'
                                    : 'cursor-pointer'
                            }
                        />
                    </PaginationItem>

                    {generatePageNumbers(
                        pagination.currentPage,
                        pagination.lastPage,
                    ).map((page, index) => {
                        if (
                            page === 'ellipsis-start' ||
                            page === 'ellipsis-end'
                        ) {
                            return (
                                <PaginationItem key={`ellipsis-${index}`}>
                                    <PaginationEllipsis />
                                </PaginationItem>
                            );
                        }

                        return (
                            <PaginationItem key={page}>
                                <PaginationLink
                                    onClick={(e) => {
                                        e.preventDefault();
                                        goTo(page as number);
                                    }}
                                    isActive={pagination.currentPage === page}
                                    className="cursor-pointer"
                                >
                                    {page}
                                </PaginationLink>
                            </PaginationItem>
                        );
                    })}

                    <PaginationItem>
                        <PaginationNext
                            onClick={(e) => {
                                e.preventDefault();
                                if (
                                    pagination.currentPage < pagination.lastPage
                                ) {
                                    goTo(pagination.currentPage + 1);
                                }
                            }}
                            className={
                                pagination.currentPage === pagination.lastPage
                                    ? 'pointer-events-none opacity-50'
                                    : 'cursor-pointer'
                            }
                        />
                    </PaginationItem>
                </PaginationContent>
            </Pagination>
        </div>
    );
}
