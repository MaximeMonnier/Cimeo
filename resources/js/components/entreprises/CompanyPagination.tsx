import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import React from 'react';
import type { PaginationState } from '@/hooks/use-paginated-fetch';

interface CompanyPaginationProps {
    pagination: PaginationState;
    onPageChange: (page: number) => void;
    searchQuery?: string;
    /** Nom (singulier) de l'élément paginé. Défaut : 'résultat' si recherche active, sinon 'entreprise'. */
    itemNoun?: string;
}

// Fonction pour générer les numéros de page à afficher
const generatePageNumbers = (
    currentPage: number,
    lastPage: number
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
}: CompanyPaginationProps) {
    if (pagination.lastPage <= 1) {
        return null;
    }

    const noun = itemNoun ?? (searchQuery ? 'résultat' : 'entreprise');

    return (
        <div className="flex flex-col items-center gap-4 sm:flex-row sm:justify-between">
            <p className="text-sm text-muted-foreground">
                Affichage de la page {pagination.currentPage} sur{' '}
                {pagination.lastPage} ({pagination.total}{' '}
                {noun}
                {pagination.total > 1 ? 's' : ''} au total)
            </p>

            <Pagination>
                <PaginationContent>
                    <PaginationItem>
                        <PaginationPrevious
                            onClick={(e) => {
                                e.preventDefault();
                                if (pagination.currentPage > 1) {
                                    onPageChange(pagination.currentPage - 1);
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
                        pagination.lastPage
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
                                        onPageChange(page as number);
                                    }}
                                    isActive={
                                        pagination.currentPage === page
                                    }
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
                                    pagination.currentPage <
                                    pagination.lastPage
                                ) {
                                    onPageChange(pagination.currentPage + 1);
                                }
                            }}
                            className={
                                pagination.currentPage ===
                                pagination.lastPage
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
