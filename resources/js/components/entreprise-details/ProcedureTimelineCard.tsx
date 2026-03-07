import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Calendar, Gavel, FileText } from "lucide-react";

interface TimelineEvent {
    id: number;
    event_type: string;
    event_date: string | null;
    description: string | null;
    court_name: string | null;
    case_number: string | null;
}

interface ProcedureTimelineCardProps {
    events: TimelineEvent[];
}

const EVENT_LABELS: Record<string, { label: string; color: string }> = {
    liquidation_judgment: { label: "Liquidation judiciaire", color: "destructive" },
    recovery_judgment: { label: "Redressement judiciaire", color: "default" },
    safeguard_judgment: { label: "Sauvegarde", color: "secondary" },
    procedure_opening: { label: "Ouverture procédure", color: "default" },
    procedure_closure: { label: "Clôture procédure", color: "secondary" },
    procedure_conversion: { label: "Conversion procédure", color: "default" },
    plan_adoption: { label: "Adoption plan", color: "secondary" },
    plan_termination: { label: "Résolution plan", color: "destructive" },
};

export function ProcedureTimelineCard({ events }: ProcedureTimelineCardProps) {
    if (events.length === 0) {
        return null;
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Calendar className="h-5 w-5" />
                    Timeline des procédures
                </CardTitle>
                <CardDescription>
                    {events.length} événement{events.length > 1 ? 's' : ''} enregistré{events.length > 1 ? 's' : ''}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <div className="relative space-y-4">
                    {/* Timeline vertical line */}
                    <div className="absolute left-4 top-0 bottom-0 w-0.5 bg-border" />

                    {events.map((event, index) => {
                        const config = EVENT_LABELS[event.event_type] || { label: event.event_type, color: "default" };

                        return (
                            <div key={event.id} className="relative pl-10">
                                {/* Timeline dot */}
                                <div className="absolute left-2.5 top-2 h-3 w-3 rounded-full bg-primary border-2 border-background" />

                                <div className="space-y-2">
                                    <div className="flex items-center justify-between">
                                        <Badge variant={config.color as any}>
                                            {config.label}
                                        </Badge>
                                        <span className="text-sm text-muted-foreground">
                                            {event.event_date ? new Date(event.event_date).toLocaleDateString('fr-FR') : '—'}
                                        </span>
                                    </div>

                                    <p className="text-sm">{event.description}</p>

                                    <div className="flex items-center gap-4 text-xs text-muted-foreground">
                                        {event.court_name && (
                                            <div className="flex items-center gap-1">
                                                <Gavel className="h-3 w-3" />
                                                {event.court_name}
                                            </div>
                                        )}
                                        {event.case_number && (
                                            <div className="flex items-center gap-1">
                                                <FileText className="h-3 w-3" />
                                                RG {event.case_number}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </CardContent>
        </Card>
    );
}
