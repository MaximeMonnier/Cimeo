import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import {
    AlertCircle,
    AlertTriangle,
    CheckCircle2,
    ChevronRight,
    Download,
    FileText,
    RefreshCw,
    RotateCcw,
    Upload,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

// =============================================================================
// Types
// =============================================================================

interface ColumnMapping {
    siren: string | null;
    raison_sociale: string | null;
    type_changement: string | null;
    date_changement: string | null;
    ancien_dirigeant: string | null;
    nouveau_dirigeant: string | null;
    greffe: string | null;
}

interface AnalysisResult {
    total_rows: number;
    detected_rows: number;
    ignored_rows: number;
    duplicate_rows: number;
    columns_detected: string[];
    column_mapping: ColumnMapping;
    preview: Record<string, string | null>[];
}

interface ImportStatus {
    id: number;
    status: 'pending' | 'processing' | 'done' | 'failed' | 'rolled_back';
    total_rows: number;
    processed_rows: number;
    skipped_rows: number;
    error_rows: number;
    error_details: { line: number; siren: string; error: string }[] | null;
    pct_complete: number;
    imported_at: string | null;
}

interface HistoryItem {
    id: number;
    filename: string;
    source: string;
    status: ImportStatus['status'];
    total_rows: number;
    processed_rows: number;
    skipped_rows: number;
    error_rows: number;
    imported_at: string | null;
    created_at: string;
}

// =============================================================================
// Helpers
// =============================================================================

const STATUS_LABELS: Record<ImportStatus['status'], string> = {
    pending:     'En attente',
    processing:  'En cours',
    done:        'Terminé',
    failed:      'Échoué',
    rolled_back: 'Annulé',
};

const STATUS_COLORS: Record<ImportStatus['status'], string> = {
    pending:     'bg-yellow-100 text-yellow-800 border-yellow-200',
    processing:  'bg-blue-100 text-blue-800 border-blue-200',
    done:        'bg-green-100 text-green-800 border-green-200',
    failed:      'bg-red-100 text-red-800 border-red-200',
    rolled_back: 'bg-gray-100 text-gray-600 border-gray-200',
};

const MAPPING_LABELS: Record<keyof ColumnMapping, string> = {
    siren:             'SIREN *',
    raison_sociale:    'Raison sociale',
    type_changement:   'Type de changement',
    date_changement:   'Date changement *',
    ancien_dirigeant:  'Ancien dirigeant',
    nouveau_dirigeant: 'Nouveau dirigeant',
    greffe:            'Greffe',
};

function fmt(n: number): string {
    return n.toLocaleString('fr-FR');
}

function downloadErrorsCsv(errorDetails: ImportStatus['error_details']): void {
    if (!errorDetails?.length) return;
    const header  = 'Ligne,SIREN,Erreur\n';
    const rows    = errorDetails.map((e) => `${e.line},"${e.siren}","${e.error.replace(/"/g, '""')}"`).join('\n');
    const blob    = new Blob([header + rows], { type: 'text/csv;charset=utf-8;' });
    const url     = URL.createObjectURL(blob);
    const a       = document.createElement('a');
    a.href        = url;
    a.download    = 'erreurs_import.csv';
    a.click();
    URL.revokeObjectURL(url);
}

// =============================================================================
// Sub-components
// =============================================================================

function StepIndicator({ step }: { step: 1 | 2 | 3 }) {
    const steps = [
        { n: 1, label: 'Upload & Analyse' },
        { n: 2, label: 'Prévisualisation' },
        { n: 3, label: 'Import & Rapport' },
    ] as const;

    return (
        <div className="flex items-center gap-2 mb-6">
            {steps.map(({ n, label }, i) => (
                <div key={n} className="flex items-center gap-2">
                    <div
                        className={`flex items-center justify-center w-7 h-7 rounded-full text-xs font-bold border-2 transition-colors ${
                            step === n
                                ? 'bg-primary text-primary-foreground border-primary'
                                : step > n
                                ? 'bg-primary/70 text-primary-foreground border-primary/70'
                                : 'bg-muted text-muted-foreground border-muted-foreground/30'
                        }`}
                    >
                        {step > n ? <CheckCircle2 className="w-4 h-4" /> : n}
                    </div>
                    <span
                        className={`text-sm font-medium ${step === n ? 'text-foreground' : 'text-muted-foreground'}`}
                    >
                        {label}
                    </span>
                    {i < steps.length - 1 && <ChevronRight className="w-4 h-4 text-muted-foreground/50" />}
                </div>
            ))}
        </div>
    );
}

function StatCard({
    label,
    value,
    color = 'default',
}: {
    label: string;
    value: number;
    color?: 'default' | 'green' | 'orange' | 'red' | 'blue';
}) {
    const colors = {
        default: 'text-foreground',
        green:   'text-green-600',
        orange:  'text-orange-500',
        red:     'text-red-600',
        blue:    'text-blue-600',
    };
    return (
        <div className="rounded-lg border bg-card p-4 text-center">
            <div className={`text-2xl font-bold ${colors[color]}`}>{fmt(value)}</div>
            <div className="text-xs text-muted-foreground mt-1">{label}</div>
        </div>
    );
}

// =============================================================================
// Step 1 — Upload & Analyse
// =============================================================================

const SESSION_EXPIRED = '__session_expired__';

function UploadStep({
    onAnalysisComplete,
}: {
    onAnalysisComplete: (result: AnalysisResult, file: File) => void;
}) {
    const csrfToken               = useCsrfToken();
    const [file, setFile]         = useState<File | null>(null);
    const [dragging, setDragging] = useState(false);
    const [loading, setLoading]   = useState(false);
    const [error, setError]       = useState<string | null>(null);
    const inputRef                = useRef<HTMLInputElement>(null);

    const handleFile = (f: File | null) => {
        if (!f) return;
        if (!f.name.match(/\.(csv|txt)$/i)) {
            setError('Seuls les fichiers .csv sont acceptés.');
            return;
        }
        if (f.size > 200 * 1024 * 1024) {
            setError('Le fichier dépasse la limite de 200 MB.');
            return;
        }
        setError(null);
        setFile(f);
    };

    const handleDrop = useCallback((e: React.DragEvent) => {
        e.preventDefault();
        setDragging(false);
        handleFile(e.dataTransfer.files[0] ?? null);
    }, []);

    const handleAnalyze = async () => {
        if (!file) return;
        setLoading(true);
        setError(null);

        const formData = new FormData();
        formData.append('file', file);

        try {
            const res = await fetch('/api/module-cessions/csv/analyze', {
                method: 'POST',
                body:   formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            });

            if (res.status === 419) {
                setError(SESSION_EXPIRED);
                return;
            }

            if (!res.ok) {
                const body = await res.json().catch(() => ({}));
                throw new Error(body.error ?? body.message ?? `Erreur ${res.status}`);
            }

            const data: AnalysisResult = await res.json();
            onAnalysisComplete(data, file);
        } catch (e: unknown) {
            setError(e instanceof Error ? e.message : 'Erreur lors de l\'analyse.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="space-y-6">
            {/* Drop zone */}
            <div
                className={`relative flex flex-col items-center justify-center gap-4 rounded-xl border-2 border-dashed p-12 transition-colors cursor-pointer ${
                    dragging
                        ? 'border-primary bg-primary/5'
                        : file
                        ? 'border-green-400 bg-green-50'
                        : 'border-muted-foreground/30 hover:border-primary/50 hover:bg-muted/30'
                }`}
                onDragOver={(e) => { e.preventDefault(); setDragging(true); }}
                onDragLeave={() => setDragging(false)}
                onDrop={handleDrop}
                onClick={() => inputRef.current?.click()}
            >
                <input
                    ref={inputRef}
                    type="file"
                    accept=".csv,.txt"
                    className="hidden"
                    onChange={(e) => handleFile(e.target.files?.[0] ?? null)}
                />

                {file ? (
                    <>
                        <CheckCircle2 className="w-10 h-10 text-green-500" />
                        <div className="text-center">
                            <p className="font-semibold text-green-700">{file.name}</p>
                            <p className="text-sm text-muted-foreground">
                                {(file.size / 1024 / 1024).toFixed(2)} MB
                            </p>
                        </div>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="absolute top-3 right-3"
                            onClick={(e) => { e.stopPropagation(); setFile(null); }}
                        >
                            <X className="w-4 h-4" />
                        </Button>
                    </>
                ) : (
                    <>
                        <Upload className="w-10 h-10 text-muted-foreground/50" />
                        <div className="text-center">
                            <p className="font-medium">Déposez votre fichier CSV ici</p>
                            <p className="text-sm text-muted-foreground">ou cliquez pour sélectionner</p>
                            <p className="text-xs text-muted-foreground mt-1">CSV uniquement · max 50 MB</p>
                        </div>
                    </>
                )}
            </div>

            {error === SESSION_EXPIRED ? (
                <div className="flex items-center gap-2 rounded-lg border border-orange-200 bg-orange-50 p-3 text-sm text-orange-700">
                    <AlertCircle className="w-4 h-4 shrink-0" />
                    <span>Votre session a expiré. Rechargez la page pour continuer.</span>
                    <Button
                        variant="outline"
                        size="sm"
                        className="ml-auto shrink-0 border-orange-300 text-orange-700 hover:bg-orange-100"
                        onClick={() => window.location.reload()}
                    >
                        <RefreshCw className="w-3 h-3 mr-1" />
                        Recharger
                    </Button>
                </div>
            ) : error ? (
                <div className="flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    <AlertCircle className="w-4 h-4 shrink-0" />
                    {error}
                </div>
            ) : null}

            <Button
                className="w-full"
                disabled={!file || loading}
                onClick={handleAnalyze}
            >
                {loading ? (
                    <>
                        <RefreshCw className="w-4 h-4 mr-2 animate-spin" />
                        Analyse en cours…
                    </>
                ) : (
                    <>
                        <FileText className="w-4 h-4 mr-2" />
                        Analyser le fichier
                    </>
                )}
            </Button>
        </div>
    );
}

// =============================================================================
// Step 2 — Prévisualisation & Confirmation
// =============================================================================

function PreviewStep({
    analysis,
    file,
    onConfirm,
    onCancel,
}: {
    analysis: AnalysisResult;
    file: File;
    onConfirm: (mapping: ColumnMapping) => void;
    onCancel: () => void;
}) {
    const [mapping, setMapping] = useState<ColumnMapping>(analysis.column_mapping);
    const [loading, setLoading] = useState(false);

    const handleConfirm = async () => {
        setLoading(true);
        onConfirm(mapping);
    };

    const fieldKeys = Object.keys(mapping) as (keyof ColumnMapping)[];

    return (
        <div className="space-y-6">
            {/* Stats */}
            <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                <StatCard label="Total lignes CSV"    value={analysis.total_rows}    color="default" />
                <StatCard label="Signaux détectés"    value={analysis.detected_rows}  color="green"   />
                <StatCard label="Lignes ignorées"     value={analysis.ignored_rows}   color="orange"  />
                <StatCard label="Doublons déjà en DB" value={analysis.duplicate_rows} color="blue"    />
            </div>

            {analysis.detected_rows === 0 && (
                <div className="flex items-center gap-2 rounded-lg border border-orange-200 bg-orange-50 p-3 text-sm text-orange-700">
                    <AlertTriangle className="w-4 h-4 shrink-0" />
                    Aucun signal de cession détecté dans ce fichier. Vérifiez le type de changement et l'année (2025 requis).
                </div>
            )}

            {/* Mapping des colonnes */}
            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="text-base">Mapping des colonnes</CardTitle>
                    <p className="text-xs text-muted-foreground">
                        Vérifiez la correspondance entre les colonnes du CSV et les champs cibles.
                        Les champs marqués * sont obligatoires.
                    </p>
                </CardHeader>
                <CardContent>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                        {fieldKeys.map((field) => (
                            <div key={field} className="flex items-center gap-3">
                                <label className="text-xs font-medium text-muted-foreground w-36 shrink-0">
                                    {MAPPING_LABELS[field]}
                                </label>
                                <select
                                    className="flex-1 rounded border border-input bg-background px-2 py-1 text-sm"
                                    value={mapping[field] ?? ''}
                                    onChange={(e) =>
                                        setMapping((m) => ({
                                            ...m,
                                            [field]: e.target.value || null,
                                        }))
                                    }
                                >
                                    <option value="">— Non mappé —</option>
                                    {analysis.columns_detected.map((col) => (
                                        <option key={col} value={col}>
                                            {col}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        ))}
                    </div>
                </CardContent>
            </Card>

            {/* Aperçu */}
            {analysis.preview.length > 0 && (
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">
                            Aperçu — {analysis.preview.length} premières lignes détectées
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    {fieldKeys.map((k) => (
                                        <TableHead key={k} className="text-xs whitespace-nowrap px-3">
                                            {MAPPING_LABELS[k].replace(' *', '')}
                                        </TableHead>
                                    ))}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {analysis.preview.map((row, i) => (
                                    <TableRow key={i}>
                                        {fieldKeys.map((k) => (
                                            <TableCell key={k} className="text-xs px-3 whitespace-nowrap max-w-[180px] truncate">
                                                {row[k] ?? <span className="text-muted-foreground/40">—</span>}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            )}

            {/* Boutons */}
            <div className="flex gap-3">
                <Button variant="outline" onClick={onCancel} className="flex-1">
                    <X className="w-4 h-4 mr-2" />
                    Annuler
                </Button>
                <Button
                    className="flex-1"
                    disabled={loading || analysis.detected_rows === 0 || !mapping.siren || !mapping.date_changement}
                    onClick={handleConfirm}
                >
                    {loading ? (
                        <>
                            <RefreshCw className="w-4 h-4 mr-2 animate-spin" />
                            Envoi en cours…
                        </>
                    ) : (
                        <>
                            <Upload className="w-4 h-4 mr-2" />
                            Confirmer l'import ({fmt(analysis.detected_rows - analysis.duplicate_rows)} lignes)
                        </>
                    )}
                </Button>
            </div>
        </div>
    );
}

// =============================================================================
// Step 3 — Progression & Rapport
// =============================================================================

function ProgressStep({
    importId,
    onReset,
    onHistoryRefresh,
}: {
    importId: number;
    onReset: () => void;
    onHistoryRefresh: () => void;
}) {
    const [status, setStatus] = useState<ImportStatus | null>(null);
    const [rolling, setRolling] = useState(false);
    const pollingRef = useRef<ReturnType<typeof setInterval> | null>(null);

    const fetchStatus = useCallback(async () => {
        try {
            const res  = await fetch(`/api/module-cessions/csv/import/${importId}/status`);
            const data: ImportStatus = await res.json();
            setStatus(data);

            if (data.status === 'done' || data.status === 'failed' || data.status === 'rolled_back') {
                if (pollingRef.current) {
                    clearInterval(pollingRef.current);
                }
                onHistoryRefresh();
            }
        } catch {
            // Ignore réseau
        }
    }, [importId, onHistoryRefresh]);

    useEffect(() => {
        fetchStatus();
        pollingRef.current = setInterval(fetchStatus, 2000);
        return () => {
            if (pollingRef.current) clearInterval(pollingRef.current);
        };
    }, [fetchStatus]);

    const csrfToken = useCsrfToken();

    const handleRollback = async () => {
        if (!confirm('Supprimer toutes les lignes importées par ce batch ? Cette action est irréversible.')) return;
        setRolling(true);
        try {
            const res = await fetch(`/api/module-cessions/csv/import/${importId}`, {
                method:  'DELETE',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            });
            if (res.ok) {
                await fetchStatus();
                onHistoryRefresh();
            }
        } finally {
            setRolling(false);
        }
    };

    if (!status) {
        return (
            <div className="flex items-center justify-center py-12">
                <RefreshCw className="w-6 h-6 animate-spin text-muted-foreground" />
            </div>
        );
    }

    const isRunning = status.status === 'pending' || status.status === 'processing';
    const isDone    = status.status === 'done';
    const isFailed  = status.status === 'failed';

    return (
        <div className="space-y-6">
            {/* Statut + barre de progression */}
            <Card>
                <CardContent className="pt-6 space-y-4">
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-2">
                            {isRunning && <RefreshCw className="w-4 h-4 animate-spin text-blue-500" />}
                            {isDone    && <CheckCircle2 className="w-4 h-4 text-green-500" />}
                            {isFailed  && <AlertCircle  className="w-4 h-4 text-red-500" />}
                            <span
                                className={`text-sm font-semibold ${
                                    isDone   ? 'text-green-700'
                                    : isFailed ? 'text-red-700'
                                    : 'text-blue-700'
                                }`}
                            >
                                {STATUS_LABELS[status.status]}
                            </span>
                        </div>
                        <span className="text-sm font-mono text-muted-foreground">
                            {status.pct_complete}%
                        </span>
                    </div>

                    <div className="h-3 rounded-full bg-muted overflow-hidden">
                        <div
                            className={`h-full rounded-full transition-all duration-500 ${
                                isDone   ? 'bg-green-500'
                                : isFailed ? 'bg-red-500'
                                : 'bg-blue-500'
                            }`}
                            style={{ width: `${status.pct_complete}%` }}
                        />
                    </div>

                    <div className="grid grid-cols-3 gap-3 text-center text-xs">
                        <div>
                            <div className="font-semibold text-green-600">{fmt(status.processed_rows)}</div>
                            <div className="text-muted-foreground">Importées</div>
                        </div>
                        <div>
                            <div className="font-semibold text-orange-500">{fmt(status.skipped_rows)}</div>
                            <div className="text-muted-foreground">Ignorées</div>
                        </div>
                        <div>
                            <div className="font-semibold text-red-600">{fmt(status.error_rows)}</div>
                            <div className="text-muted-foreground">Erreurs</div>
                        </div>
                    </div>

                    {isRunning && (
                        <p className="text-xs text-center text-muted-foreground">
                            Actualisation automatique toutes les 2 secondes…
                        </p>
                    )}
                </CardContent>
            </Card>

            {/* Rapport final */}
            {(isDone || isFailed) && (
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">
                            {isDone ? 'Rapport d\'import' : 'Rapport d\'erreur'}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <Table>
                            <TableBody>
                                <TableRow>
                                    <TableCell className="text-muted-foreground text-sm">Total lignes signal</TableCell>
                                    <TableCell className="font-semibold text-right">{fmt(status.total_rows)}</TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell className="text-muted-foreground text-sm">Importées avec succès</TableCell>
                                    <TableCell className="font-semibold text-green-600 text-right">{fmt(status.processed_rows)}</TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell className="text-muted-foreground text-sm">Ignorées / doublons</TableCell>
                                    <TableCell className="font-semibold text-orange-500 text-right">{fmt(status.skipped_rows)}</TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell className="text-muted-foreground text-sm">Erreurs</TableCell>
                                    <TableCell className="font-semibold text-red-600 text-right">{fmt(status.error_rows)}</TableCell>
                                </TableRow>
                                {status.imported_at && (
                                    <TableRow>
                                        <TableCell className="text-muted-foreground text-sm">Terminé le</TableCell>
                                        <TableCell className="text-right text-sm">
                                            {new Date(status.imported_at).toLocaleString('fr-FR')}
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>

                        <div className="flex flex-wrap gap-2">
                            {status.error_details && status.error_details.length > 0 && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => downloadErrorsCsv(status.error_details)}
                                >
                                    <Download className="w-4 h-4 mr-2" />
                                    Télécharger les erreurs ({status.error_rows})
                                </Button>
                            )}

                            {isDone && (
                                <Button
                                    variant="destructive"
                                    size="sm"
                                    disabled={rolling}
                                    onClick={handleRollback}
                                >
                                    {rolling ? (
                                        <RefreshCw className="w-4 h-4 mr-2 animate-spin" />
                                    ) : (
                                        <RotateCcw className="w-4 h-4 mr-2" />
                                    )}
                                    Rollback (supprimer cet import)
                                </Button>
                            )}

                            <Button variant="outline" size="sm" onClick={onReset} className="ml-auto">
                                <Upload className="w-4 h-4 mr-2" />
                                Nouvel import
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            )}

            {/* Rollback done */}
            {status.status === 'rolled_back' && (
                <div className="flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600">
                    <CheckCircle2 className="w-4 h-4 shrink-0" />
                    Import annulé. Toutes les lignes ont été supprimées.
                    <Button variant="outline" size="sm" onClick={onReset} className="ml-auto">
                        Nouvel import
                    </Button>
                </div>
            )}
        </div>
    );
}

// =============================================================================
// History Table
// =============================================================================

function HistoryTable({
    history,
    onRefresh,
}: {
    history: HistoryItem[];
    onRefresh: () => void;
}) {
    const csrfToken = useCsrfToken();
    const [rolling, setRolling] = useState<number | null>(null);

    const handleRollback = async (id: number) => {
        if (!confirm('Supprimer toutes les lignes de cet import ?')) return;
        setRolling(id);
        try {
            await fetch(`/api/module-cessions/csv/import/${id}`, {
                method:  'DELETE',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            });
            onRefresh();
        } finally {
            setRolling(null);
        }
    };

    if (history.length === 0) return null;

    return (
        <Card>
            <CardHeader className="pb-3 flex flex-row items-center justify-between">
                <CardTitle className="text-base">Historique des imports</CardTitle>
                <Button variant="ghost" size="sm" onClick={onRefresh}>
                    <RefreshCw className="w-4 h-4" />
                </Button>
            </CardHeader>
            <CardContent className="p-0 overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="pl-4">Fichier</TableHead>
                            <TableHead>Date</TableHead>
                            <TableHead>Statut</TableHead>
                            <TableHead className="text-right">Total</TableHead>
                            <TableHead className="text-right">Importées</TableHead>
                            <TableHead className="text-right">Erreurs</TableHead>
                            <TableHead></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {history.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="pl-4 max-w-[200px] truncate text-sm font-medium">
                                    {item.filename}
                                </TableCell>
                                <TableCell className="text-xs text-muted-foreground whitespace-nowrap">
                                    {new Date(item.created_at).toLocaleString('fr-FR', {
                                        day:   '2-digit',
                                        month: '2-digit',
                                        year:  'numeric',
                                        hour:  '2-digit',
                                        minute:'2-digit',
                                    })}
                                </TableCell>
                                <TableCell>
                                    <span
                                        className={`inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium ${STATUS_COLORS[item.status]}`}
                                    >
                                        {STATUS_LABELS[item.status]}
                                    </span>
                                </TableCell>
                                <TableCell className="text-right text-sm">{fmt(item.total_rows)}</TableCell>
                                <TableCell className="text-right text-sm text-green-600">{fmt(item.processed_rows)}</TableCell>
                                <TableCell className="text-right text-sm text-red-600">{fmt(item.error_rows)}</TableCell>
                                <TableCell className="text-right pr-4">
                                    {item.status === 'done' && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="text-destructive hover:text-destructive h-7 px-2"
                                            disabled={rolling === item.id}
                                            onClick={() => handleRollback(item.id)}
                                        >
                                            {rolling === item.id ? (
                                                <RefreshCw className="w-3 h-3 animate-spin" />
                                            ) : (
                                                <RotateCcw className="w-3 h-3" />
                                            )}
                                        </Button>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    );
}

// =============================================================================
// Page principale
// =============================================================================

export default function CsvImport() {
    const [step, setStep]         = useState<1 | 2 | 3>(1);
    const [analysis, setAnalysis] = useState<AnalysisResult | null>(null);
    const [file, setFile]         = useState<File | null>(null);
    const [importId, setImportId] = useState<number | null>(null);
    const [history, setHistory]   = useState<HistoryItem[]>([]);
    const [loadingHistory, setLoadingHistory] = useState(true);

    const fetchHistory = useCallback(async () => {
        try {
            const res  = await fetch('/api/module-cessions/csv/history');
            const data = await res.json();
            setHistory(Array.isArray(data.data) ? data.data : []);
        } catch {
            // ignore
        } finally {
            setLoadingHistory(false);
        }
    }, []);

    useEffect(() => {
        fetchHistory();
    }, [fetchHistory]);

    const handleAnalysisComplete = (result: AnalysisResult, f: File) => {
        setAnalysis(result);
        setFile(f);
        setStep(2);
    };

    const csrfToken = useCsrfToken();

    const handleConfirm = async (mapping: ColumnMapping) => {
        if (!file) return;

        const formData = new FormData();
        formData.append('file', file);
        formData.append('column_mapping', JSON.stringify(mapping));

        try {
            const res = await fetch('/api/module-cessions/csv/import', {
                method:  'POST',
                body:    formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            });

            if (res.status === 419) {
                if (confirm('Votre session a expiré. Rechargez la page pour continuer.\n\nRecharger maintenant ?')) {
                    window.location.reload();
                }
                return;
            }

            if (!res.ok) {
                const body = await res.json().catch(() => ({}));
                throw new Error(body.error ?? body.message ?? `Erreur ${res.status}`);
            }

            const data = await res.json();
            setImportId(data.id);
            setStep(3);
            fetchHistory();
        } catch (e: unknown) {
            alert(e instanceof Error ? e.message : 'Erreur lors du lancement de l\'import.');
        }
    };

    const handleReset = () => {
        setStep(1);
        setAnalysis(null);
        setFile(null);
        setImportId(null);
        fetchHistory();
    };

    return (
        <AppSidebarLayout>
            <div className="max-w-4xl mx-auto space-y-8">
                {/* En-tête */}
                <div>
                    <h1 className="text-2xl font-bold">Import CSV — RCS DataInfogreffe</h1>
                    <p className="text-muted-foreground text-sm mt-1">
                        Importez les fichiers de modifications RCS (changements de dirigeant, d'associé, dissolution…)
                        pour enrichir la détection de cessions 2025.
                    </p>
                </div>

                {/* Wizard */}
                <Card>
                    <CardContent className="pt-6">
                        <StepIndicator step={step} />

                        {step === 1 && (
                            <UploadStep onAnalysisComplete={handleAnalysisComplete} />
                        )}

                        {step === 2 && analysis && file && (
                            <PreviewStep
                                analysis={analysis}
                                file={file}
                                onConfirm={handleConfirm}
                                onCancel={handleReset}
                            />
                        )}

                        {step === 3 && importId !== null && (
                            <ProgressStep
                                importId={importId}
                                onReset={handleReset}
                                onHistoryRefresh={fetchHistory}
                            />
                        )}
                    </CardContent>
                </Card>

                {/* Historique */}
                {!loadingHistory && (
                    <HistoryTable history={history} onRefresh={fetchHistory} />
                )}
            </div>
        </AppSidebarLayout>
    );
}
