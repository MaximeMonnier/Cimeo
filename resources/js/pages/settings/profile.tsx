import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-sidebar-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Eye, EyeOff, LoaderCircle, Lock, User } from 'lucide-react';

interface Props {
    auth: {
        user: {
            name: string;
            email: string;
        };
    };
    status?: string;
}

export default function Profile({ auth, status }: Props) {
    // ── Formulaire infos ──────────────────────────────────────────────────────
    const profileForm = useForm({
        name: auth.user.name,
        email: auth.user.email,
    });

    function submitProfile(e: React.FormEvent) {
        e.preventDefault();
        profileForm.patch('/profile');
    }

    // ── Formulaire mot de passe ───────────────────────────────────────────────
    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const [showCurrent, setShowCurrent] = useState(false);
    const [showNew, setShowNew] = useState(false);
    const [showConfirm, setShowConfirm] = useState(false);

    function submitPassword(e: React.FormEvent) {
        e.preventDefault();
        passwordForm.put('/password', {
            onSuccess: () => passwordForm.reset(),
        });
    }

    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-foreground">Mon profil</h1>
                    <p className="text-sm text-muted-foreground">
                        Gérez vos informations personnelles et votre mot de passe.
                    </p>
                </div>

                {/* ── Infos du compte ─────────────────────────────────────── */}
                <div className="rounded-xl border bg-card p-6">
                    <div className="mb-4 flex items-center gap-2">
                        <User className="h-4 w-4 text-primary" />
                        <h2 className="text-base font-semibold">Informations du compte</h2>
                    </div>

                    <form onSubmit={submitProfile} className="space-y-4">
                        <div className="space-y-1.5">
                            <label htmlFor="name" className="text-sm font-medium">
                                Nom
                            </label>
                            <Input
                                id="name"
                                value={profileForm.data.name}
                                onChange={(e) => profileForm.setData('name', e.target.value)}
                                disabled={profileForm.processing}
                            />
                            {profileForm.errors.name && (
                                <p className="text-xs text-red-500">{profileForm.errors.name}</p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="email" className="text-sm font-medium">
                                Email
                            </label>
                            <Input
                                id="email"
                                type="email"
                                value={profileForm.data.email}
                                onChange={(e) => profileForm.setData('email', e.target.value)}
                                disabled={profileForm.processing}
                            />
                            {profileForm.errors.email && (
                                <p className="text-xs text-red-500">{profileForm.errors.email}</p>
                            )}
                        </div>

                        <div className="flex items-center gap-3">
                            <Button type="submit" disabled={profileForm.processing}>
                                {profileForm.processing && (
                                    <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                )}
                                Enregistrer
                            </Button>
                            {profileForm.recentlySuccessful && (
                                <p className="text-sm text-green-600">Modifications enregistrées.</p>
                            )}
                        </div>
                    </form>
                </div>

                {/* ── Mot de passe ─────────────────────────────────────────── */}
                <div className="rounded-xl border bg-card p-6">
                    <div className="mb-4 flex items-center gap-2">
                        <Lock className="h-4 w-4 text-primary" />
                        <h2 className="text-base font-semibold">Changer le mot de passe</h2>
                    </div>

                    <form onSubmit={submitPassword} className="space-y-4">
                        <PasswordField
                            id="current_password"
                            label="Mot de passe actuel"
                            value={passwordForm.data.current_password}
                            onChange={(v) => passwordForm.setData('current_password', v)}
                            error={passwordForm.errors.current_password}
                            show={showCurrent}
                            onToggle={() => setShowCurrent((v) => !v)}
                            disabled={passwordForm.processing}
                            autoComplete="current-password"
                        />
                        <PasswordField
                            id="new_password"
                            label="Nouveau mot de passe"
                            value={passwordForm.data.password}
                            onChange={(v) => passwordForm.setData('password', v)}
                            error={passwordForm.errors.password}
                            show={showNew}
                            onToggle={() => setShowNew((v) => !v)}
                            disabled={passwordForm.processing}
                            autoComplete="new-password"
                        />
                        <PasswordField
                            id="password_confirmation"
                            label="Confirmer le mot de passe"
                            value={passwordForm.data.password_confirmation}
                            onChange={(v) => passwordForm.setData('password_confirmation', v)}
                            error={passwordForm.errors.password_confirmation}
                            show={showConfirm}
                            onToggle={() => setShowConfirm((v) => !v)}
                            disabled={passwordForm.processing}
                            autoComplete="new-password"
                        />

                        <div className="flex items-center gap-3">
                            <Button type="submit" disabled={passwordForm.processing}>
                                {passwordForm.processing && (
                                    <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                )}
                                Mettre à jour
                            </Button>
                            {passwordForm.recentlySuccessful && (
                                <p className="text-sm text-green-600">Mot de passe mis à jour.</p>
                            )}
                        </div>
                    </form>
                </div>
            </div>
        </AppLayout>
    );
}

// ── Composant champ mot de passe réutilisable ─────────────────────────────────

function PasswordField({
    id,
    label,
    value,
    onChange,
    error,
    show,
    onToggle,
    disabled,
    autoComplete,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (v: string) => void;
    error?: string;
    show: boolean;
    onToggle: () => void;
    disabled: boolean;
    autoComplete?: string;
}) {
    return (
        <div className="space-y-1.5">
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            <div className="relative">
                <Input
                    id={id}
                    type={show ? 'text' : 'password'}
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    disabled={disabled}
                    autoComplete={autoComplete}
                    className="pr-10"
                />
                <button
                    type="button"
                    onClick={onToggle}
                    className="absolute inset-y-0 right-0 flex items-center px-3 text-muted-foreground hover:text-foreground"
                    tabIndex={-1}
                >
                    {show ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                </button>
            </div>
            {error && <p className="text-xs text-red-500">{error}</p>}
        </div>
    );
}
