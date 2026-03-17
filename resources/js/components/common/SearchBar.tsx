import { Input } from '@/components/ui/input';
import { Search, X } from 'lucide-react';
import React from 'react';

interface SearchBarProps {
    value: string;
    onChange: (value: string) => void;
    onClear?: () => void;
    placeholder?: string;
    disabled?: boolean;
    showResultsCount?: boolean;
    resultsCount?: number;
}

export function SearchBar({
    value,
    onChange,
    onClear,
    placeholder = 'Rechercher...',
    disabled = false,
    showResultsCount = false,
    resultsCount = 0,
}: SearchBarProps) {
    return (
        <div className="flex items-center gap-4">
            <div className="relative max-w-md flex-1">
                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    type="text"
                    placeholder={placeholder}
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    className="pr-10 pl-10"
                    disabled={disabled}
                />
                {value && onClear && (
                    <button
                        onClick={onClear}
                        className="absolute top-1/2 right-3 -translate-y-1/2 cursor-pointer text-muted-foreground hover:text-foreground"
                        type="button"
                    >
                        <X className="h-4 w-4" />
                    </button>
                )}
            </div>
            {showResultsCount && value && (
                <p className="text-sm text-muted-foreground">
                    {resultsCount} résultat{resultsCount > 1 ? 's' : ''} trouvé
                    {resultsCount > 1 ? 's' : ''}
                </p>
            )}
        </div>
    );
}
