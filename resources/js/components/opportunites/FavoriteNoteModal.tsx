import { Button } from '@/components/ui/button';
import type { Company } from '@/types';
import { X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Props {
    company: Company | null;
    onClose: () => void;
    onSave: (companyId: number, note: string) => void;
}

export function FavoriteNoteModal({ company, onClose, onSave }: Props) {
    const [note, setNote] = useState('');
    const textareaRef = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        if (company) {
            setNote(company.favorite_note ?? '');
            setTimeout(() => textareaRef.current?.focus(), 50);
        }
    }, [company]);

    if (!company) return null;

    const handleSave = () => {
        onSave(company.id, note);
        onClose();
    };

    const handleKeyDown = (e: React.KeyboardEvent) => {
        if (e.key === 'Escape') onClose();
    };

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/50"
            onClick={(e) => e.target === e.currentTarget && onClose()}
            onKeyDown={handleKeyDown}
        >
            <div className="w-full max-w-md rounded-lg border bg-background p-6 shadow-xl">
                <div className="mb-4 flex items-start justify-between">
                    <div>
                        <h3 className="text-base font-semibold">Note sur le favori</h3>
                        <p className="mt-0.5 text-sm text-muted-foreground">{company.name}</p>
                    </div>
                    <button
                        onClick={onClose}
                        className="ml-4 flex h-7 w-7 cursor-pointer items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <textarea
                    ref={textareaRef}
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                    placeholder="Ex : À contacter en priorité, dossier intéressant secteur tech…"
                    maxLength={1000}
                    rows={4}
                    className="w-full resize-none rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                />
                <p className="mt-1 text-right text-xs text-muted-foreground">
                    {note.length}/1000
                </p>

                <div className="mt-4 flex justify-end gap-2">
                    <Button variant="outline" size="sm" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button size="sm" onClick={handleSave}>
                        Enregistrer
                    </Button>
                </div>
            </div>
        </div>
    );
}
