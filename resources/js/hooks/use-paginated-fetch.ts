import { useState, useEffect, useCallback, useRef } from 'react';
import type { PaginatedResponse } from '@/types';

export interface PaginationState {
    currentPage: number;
    lastPage: number;
    total: number;
    perPage: number;
}

interface UsePaginatedFetchOptions {
    perPage?: number;
}

interface UsePaginatedFetchResult<T> {
    data: T[];
    loading: boolean;
    error: string | null;
    pagination: PaginationState;
    setPage: (page: number) => void;
    refetch: () => void;
}

type ParamValue = string | number | boolean | string[] | null | undefined;

function buildSearchParams(
    params: Record<string, ParamValue>,
    page: number,
    perPage: number
): URLSearchParams {
    const searchParams = new URLSearchParams({
        page: page.toString(),
        per_page: perPage.toString(),
    });

    for (const [key, value] of Object.entries(params)) {
        if (value === null || value === undefined || value === '' || value === false) continue;
        if (Array.isArray(value)) {
            value.forEach(v => searchParams.append(key, v));
        } else {
            searchParams.append(key, String(value));
        }
    }

    return searchParams;
}

export function usePaginatedFetch<T>(
    url: string,
    params: Record<string, ParamValue>,
    options: UsePaginatedFetchOptions = {}
): UsePaginatedFetchResult<T> {
    const { perPage = 20 } = options;

    const paramsKey = JSON.stringify(params);

    // State atomique : page + clés pour détecter les changements externes
    const [internalState, setInternalState] = useState({
        page: 1,
        paramsKey,
        urlKey: url,
    });

    // Déclencheur de refetch indépendant (incrémenté par refetch())
    const [refetchTrigger, setRefetchTrigger] = useState(0);

    const [data, setData] = useState<T[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [paginationState, setPaginationState] = useState<PaginationState>({
        currentPage: 1,
        lastPage: 1,
        total: 0,
        perPage,
    });

    // Quand url ou params changent depuis l'extérieur → reset page à 1
    useEffect(() => {
        setInternalState(prev => {
            if (prev.urlKey === url && prev.paramsKey === paramsKey) return prev;
            return { page: 1, paramsKey, urlKey: url };
        });
    }, [url, paramsKey]);

    // Prévention des race conditions via requestId
    const requestIdRef = useRef(0);

    // Effect de fetch : se déclenche sur changement de state ou refetch explicite
    useEffect(() => {
        const currentId = ++requestIdRef.current;
        setLoading(true);
        setError(null);

        const parsedParams = JSON.parse(internalState.paramsKey) as Record<string, ParamValue>;
        const searchParams = buildSearchParams(parsedParams, internalState.page, perPage);

        fetch(`${internalState.urlKey}?${searchParams}`)
            .then(r => r.json())
            .then((response: PaginatedResponse<T>) => {
                if (currentId !== requestIdRef.current) return;
                setData(response.data);
                setPaginationState({
                    currentPage: response.current_page,
                    lastPage: response.last_page,
                    total: response.total,
                    perPage: response.per_page,
                });
            })
            .catch(err => {
                if (currentId !== requestIdRef.current) return;
                console.error('usePaginatedFetch error:', err);
                setError('Erreur lors du chargement des données.');
            })
            .finally(() => {
                if (currentId !== requestIdRef.current) return;
                setLoading(false);
            });
    }, [internalState, refetchTrigger, perPage]);

    const setPage = useCallback((page: number) => {
        setInternalState(prev => ({ ...prev, page }));
    }, []);

    const refetch = useCallback(() => {
        setRefetchTrigger(n => n + 1);
    }, []);

    return { data, loading, error, pagination: paginationState, setPage, refetch };
}
