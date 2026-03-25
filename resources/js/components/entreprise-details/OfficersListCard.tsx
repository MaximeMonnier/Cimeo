import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Users, User } from "lucide-react";

interface Officer {
    id: number;
    full_name: string;
    role: string | null;
    role_type: string | null;
    appointment_date: string | null;
}

interface OfficersListCardProps {
    officers: Officer[];
}

const ROLE_TYPE_LABELS: Record<string, { label: string; color: string }> = {
    executive: { label: "Direction", color: "default" },
    board: { label: "Conseil", color: "secondary" },
    officer: { label: "Mandataire", color: "outline" },
    legal: { label: "Juridique", color: "outline" },
};

export function OfficersListCard({ officers }: OfficersListCardProps) {
    if (officers.length === 0) {
        return null;
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Users className="h-5 w-5" />
                    Dirigeants & Mandataires
                </CardTitle>
                <CardDescription>
                    {officers.length} personne{officers.length > 1 ? 's' : ''} en fonction
                </CardDescription>
            </CardHeader>
            <CardContent>
                <div className="space-y-3">
                    {officers.map((officer) => {
                        const roleConfig = ROLE_TYPE_LABELS[officer.role_type ?? 'officer'] || ROLE_TYPE_LABELS.officer;

                        return (
                            <div
                                key={officer.id}
                                className="flex items-start justify-between p-3 rounded-lg border"
                            >
                                <div className="flex items-start gap-3">
                                    <div className="mt-1">
                                        <User className="h-4 w-4 text-muted-foreground" />
                                    </div>
                                    <div className="space-y-1">
                                        <p className="font-semibold">{officer.full_name}</p>
                                        <p className="text-sm text-muted-foreground">{officer.role}</p>
                                        {officer.appointment_date && (
                                            <p className="text-xs text-muted-foreground">
                                                En fonction depuis{' '}
                                                {new Date(officer.appointment_date).toLocaleDateString('fr-FR')}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <Badge variant={roleConfig.color as any}>
                                    {roleConfig.label}
                                </Badge>
                            </div>
                        );
                    })}
                </div>
            </CardContent>
        </Card>
    );
}
