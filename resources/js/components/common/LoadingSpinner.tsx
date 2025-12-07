import { Loader2 } from 'lucide-react';
import React from 'react';

interface LoadingSpinnerProps {
    message?: string;
    size?: 'sm' | 'md' | 'lg';
}

const sizeClasses = {
    sm: 'h-4 w-4',
    md: 'h-8 w-8',
    lg: 'h-12 w-12',
};

export function LoadingSpinner({ message, size = 'md' }: LoadingSpinnerProps) {
    return (
        <div className="flex flex-col items-center justify-center gap-2 py-8">
            <Loader2
                className={`${sizeClasses[size]} animate-spin text-primary`}
            />
            {message && (
                <p className="text-sm text-muted-foreground">{message}</p>
            )}
        </div>
    );
}
