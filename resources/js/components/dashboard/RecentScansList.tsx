import { Building2, Clock } from 'lucide-react';
import React from 'react';
import type { Company } from '@/types';

interface RecentScansListProps {
    scans: Company[];
}

export function RecentScansList({ scans }: RecentScansListProps) {
    if (scans.length === 0) {
        return null;
    }

    return (
        <div className="rounded-lg border bg-card p-6 shadow-sm">
            <div className="mb-4 flex items-center gap-2">
                <Clock className="h-5 w-5 text-primary" />
                <h3 className="text-lg font-semibold">
                    Dernières entreprises synchronisées
                </h3>
            </div>
            <div className="space-y-3">
                {scans.map((scan) => (
                    <a
                        key={scan.id}
                        href={`/entreprise/${scan.siren}`}
                        className="flex items-center justify-between rounded-lg border p-4 transition-colors hover:bg-muted/50"
                    >
                        <div className="flex items-center gap-3">
                            <Building2 className="h-5 w-5 text-primary" />
                            <div>
                                <p className="font-medium">{scan.name}</p>
                                <p className="text-sm text-muted-foreground">
                                    SIREN: {scan.siren}
                                </p>
                            </div>
                        </div>
                        <div className="text-right">
                            <span className="inline-flex items-center rounded-full bg-primary/10 px-2 py-1 text-xs font-medium text-primary">
                                {scan.bodacc_announcements_count || scan.bodacc_announcements?.length || 0}{' '}
                                annonces
                            </span>
                        </div>
                    </a>
                ))}
            </div>
        </div>
    );
}
