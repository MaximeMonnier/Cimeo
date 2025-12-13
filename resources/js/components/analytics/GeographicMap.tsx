import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { MapPin } from 'lucide-react';
import { useEffect, useState } from 'react';
import { MapContainer, TileLayer, CircleMarker, Popup } from 'react-leaflet';
import L from 'leaflet';

interface GeographicMapProps {
    data: Array<{
        department: string;
        count: number;
        excellent: number;
        good: number;
        avg_score: number;
    }>;
}

// Coordonnées approximatives des départements français
const departmentCoordinates: Record<
    string,
    { lat: number; lng: number; name: string }
> = {
    '01': { lat: 46.2, lng: 5.2, name: 'Ain' },
    '02': { lat: 49.5, lng: 3.4, name: 'Aisne' },
    '03': { lat: 46.3, lng: 3.3, name: 'Allier' },
    '04': { lat: 44.1, lng: 6.2, name: 'Alpes-de-Haute-Provence' },
    '05': { lat: 44.7, lng: 6.2, name: 'Hautes-Alpes' },
    '06': { lat: 43.7, lng: 7.2, name: 'Alpes-Maritimes' },
    '07': { lat: 44.7, lng: 4.4, name: 'Ardèche' },
    '08': { lat: 49.6, lng: 4.6, name: 'Ardennes' },
    '09': { lat: 43.0, lng: 1.5, name: 'Ariège' },
    '10': { lat: 48.3, lng: 4.1, name: 'Aube' },
    '11': { lat: 43.2, lng: 2.4, name: 'Aude' },
    '12': { lat: 44.3, lng: 2.7, name: 'Aveyron' },
    '13': { lat: 43.5, lng: 5.4, name: 'Bouches-du-Rhône' },
    '14': { lat: 49.1, lng: -0.3, name: 'Calvados' },
    '15': { lat: 45.1, lng: 2.6, name: 'Cantal' },
    '16': { lat: 45.7, lng: 0.2, name: 'Charente' },
    '17': { lat: 45.7, lng: -0.6, name: 'Charente-Maritime' },
    '18': { lat: 47.1, lng: 2.4, name: 'Cher' },
    '19': { lat: 45.3, lng: 1.8, name: 'Corrèze' },
    '21': { lat: 47.3, lng: 4.8, name: "Côte-d'Or" },
    '22': { lat: 48.5, lng: -2.8, name: "Côtes-d'Armor" },
    '23': { lat: 46.1, lng: 2.1, name: 'Creuse' },
    '24': { lat: 45.2, lng: 0.7, name: 'Dordogne' },
    '25': { lat: 47.2, lng: 6.4, name: 'Doubs' },
    '26': { lat: 44.7, lng: 5.2, name: 'Drôme' },
    '27': { lat: 49.1, lng: 0.9, name: 'Eure' },
    '28': { lat: 48.4, lng: 1.5, name: 'Eure-et-Loir' },
    '29': { lat: 48.2, lng: -4.1, name: 'Finistère' },
    '30': { lat: 43.9, lng: 4.1, name: 'Gard' },
    '31': { lat: 43.6, lng: 1.4, name: 'Haute-Garonne' },
    '32': { lat: 43.7, lng: 0.6, name: 'Gers' },
    '33': { lat: 44.8, lng: -0.6, name: 'Gironde' },
    '34': { lat: 43.6, lng: 3.5, name: 'Hérault' },
    '35': { lat: 48.1, lng: -1.7, name: 'Ille-et-Vilaine' },
    '36': { lat: 46.8, lng: 1.7, name: 'Indre' },
    '37': { lat: 47.3, lng: 0.7, name: 'Indre-et-Loire' },
    '38': { lat: 45.2, lng: 5.7, name: 'Isère' },
    '39': { lat: 46.7, lng: 5.6, name: 'Jura' },
    '40': { lat: 43.9, lng: -0.5, name: 'Landes' },
    '41': { lat: 47.6, lng: 1.3, name: 'Loir-et-Cher' },
    '42': { lat: 45.4, lng: 4.4, name: 'Loire' },
    '43': { lat: 45.0, lng: 3.9, name: 'Haute-Loire' },
    '44': { lat: 47.2, lng: -1.6, name: 'Loire-Atlantique' },
    '45': { lat: 47.9, lng: 2.3, name: 'Loiret' },
    '46': { lat: 44.6, lng: 1.6, name: 'Lot' },
    '47': { lat: 44.3, lng: 0.6, name: 'Lot-et-Garonne' },
    '48': { lat: 44.5, lng: 3.5, name: 'Lozère' },
    '49': { lat: 47.5, lng: -0.6, name: 'Maine-et-Loire' },
    '50': { lat: 49.1, lng: -1.3, name: 'Manche' },
    '51': { lat: 49.0, lng: 4.0, name: 'Marne' },
    '52': { lat: 48.1, lng: 5.2, name: 'Haute-Marne' },
    '53': { lat: 48.1, lng: -0.8, name: 'Mayenne' },
    '54': { lat: 48.7, lng: 6.2, name: 'Meurthe-et-Moselle' },
    '55': { lat: 49.0, lng: 5.4, name: 'Meuse' },
    '56': { lat: 47.7, lng: -2.8, name: 'Morbihan' },
    '57': { lat: 49.1, lng: 6.2, name: 'Moselle' },
    '58': { lat: 47.0, lng: 3.5, name: 'Nièvre' },
    '59': { lat: 50.6, lng: 3.1, name: 'Nord' },
    '60': { lat: 49.4, lng: 2.5, name: 'Oise' },
    '61': { lat: 48.6, lng: 0.1, name: 'Orne' },
    '62': { lat: 50.5, lng: 2.4, name: 'Pas-de-Calais' },
    '63': { lat: 45.7, lng: 3.1, name: 'Puy-de-Dôme' },
    '64': { lat: 43.3, lng: -0.4, name: 'Pyrénées-Atlantiques' },
    '65': { lat: 43.2, lng: 0.1, name: 'Hautes-Pyrénées' },
    '66': { lat: 42.7, lng: 2.5, name: 'Pyrénées-Orientales' },
    '67': { lat: 48.6, lng: 7.5, name: 'Bas-Rhin' },
    '68': { lat: 47.8, lng: 7.2, name: 'Haut-Rhin' },
    '69': { lat: 45.7, lng: 4.8, name: 'Rhône' },
    '70': { lat: 47.6, lng: 6.2, name: 'Haute-Saône' },
    '71': { lat: 46.6, lng: 4.6, name: 'Saône-et-Loire' },
    '72': { lat: 48.0, lng: 0.2, name: 'Sarthe' },
    '73': { lat: 45.6, lng: 6.4, name: 'Savoie' },
    '74': { lat: 46.1, lng: 6.4, name: 'Haute-Savoie' },
    '75': { lat: 48.856, lng: 2.352, name: 'Paris' },
    '76': { lat: 49.5, lng: 0.9, name: 'Seine-Maritime' },
    '77': { lat: 48.6, lng: 2.9, name: 'Seine-et-Marne' },
    '78': { lat: 48.8, lng: 1.9, name: 'Yvelines' },
    '79': { lat: 46.3, lng: -0.5, name: 'Deux-Sèvres' },
    '80': { lat: 49.9, lng: 2.3, name: 'Somme' },
    '81': { lat: 43.9, lng: 2.1, name: 'Tarn' },
    '82': { lat: 44.0, lng: 1.4, name: 'Tarn-et-Garonne' },
    '83': { lat: 43.4, lng: 6.2, name: 'Var' },
    '84': { lat: 44.0, lng: 5.1, name: 'Vaucluse' },
    '85': { lat: 46.7, lng: -1.4, name: 'Vendée' },
    '86': { lat: 46.6, lng: 0.3, name: 'Vienne' },
    '87': { lat: 45.8, lng: 1.3, name: 'Haute-Vienne' },
    '88': { lat: 48.2, lng: 6.5, name: 'Vosges' },
    '89': { lat: 47.8, lng: 3.6, name: 'Yonne' },
    '90': { lat: 47.6, lng: 6.9, name: 'Territoire de Belfort' },
    '91': { lat: 48.5, lng: 2.3, name: 'Essonne' },
    '92': { lat: 48.9, lng: 2.2, name: 'Hauts-de-Seine' },
    '93': { lat: 48.9, lng: 2.4, name: 'Seine-Saint-Denis' },
    '94': { lat: 48.8, lng: 2.5, name: 'Val-de-Marne' },
    '95': { lat: 49.0, lng: 2.1, name: "Val-d'Oise" },
};

export default function GeographicMap({ data }: GeographicMapProps) {
    const [mounted, setMounted] = useState(false);

    useEffect(() => {
        setMounted(true);
    }, []);

    const getCircleColor = (avgScore: number) => {
        if (avgScore >= 75) return '#16a34a'; // green
        if (avgScore >= 60) return '#2563eb'; // blue
        if (avgScore >= 40) return '#eab308'; // yellow
        return '#dc2626'; // red
    };

    const getCircleRadius = (count: number) => {
        return Math.min(Math.max(count * 500, 5000), 30000);
    };

    if (!mounted) {
        return (
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <MapPin className="h-5 w-5" />
                        Carte Géographique des Opportunités
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <div className="h-[500px] flex items-center justify-center bg-muted rounded-lg">
                        <p className="text-muted-foreground">
                            Chargement de la carte...
                        </p>
                    </div>
                </CardContent>
            </Card>
        );
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <MapPin className="h-5 w-5" />
                    Carte Géographique des Opportunités
                </CardTitle>
                <p className="text-sm text-muted-foreground mt-1">
                    Répartition des opportunités M&A par département. La taille
                    des cercles représente le nombre d'opportunités, la couleur
                    indique le score moyen.
                </p>
            </CardHeader>
            <CardContent>
                <div className="h-[500px] rounded-lg overflow-hidden border">
                    <MapContainer
                        center={[46.603354, 1.888334]}
                        zoom={6}
                        style={{ height: '100%', width: '100%' }}
                    >
                        <TileLayer
                            attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                            url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                        />
                        {data.map((dept) => {
                            const coords = departmentCoordinates[dept.department];
                            if (!coords) return null;

                            return (
                                <CircleMarker
                                    key={dept.department}
                                    center={[coords.lat, coords.lng]}
                                    radius={Math.min(
                                        Math.max(dept.count * 0.8, 5),
                                        25
                                    )}
                                    fillColor={getCircleColor(dept.avg_score)}
                                    color="#fff"
                                    weight={1}
                                    opacity={1}
                                    fillOpacity={0.6}
                                >
                                    <Popup>
                                        <div className="p-2">
                                            <h4 className="font-semibold">
                                                {dept.department} - {coords.name}
                                            </h4>
                                            <p className="text-sm mt-1">
                                                <strong>
                                                    {dept.count} opportunités
                                                </strong>
                                            </p>
                                            <p className="text-sm">
                                                Score moyen:{' '}
                                                <strong>
                                                    {dept.avg_score}/100
                                                </strong>
                                            </p>
                                            <div className="text-xs mt-2 space-y-1">
                                                <div className="text-green-600">
                                                    Excellentes:{' '}
                                                    {dept.excellent}
                                                </div>
                                                <div className="text-blue-600">
                                                    Bonnes: {dept.good}
                                                </div>
                                            </div>
                                        </div>
                                    </Popup>
                                </CircleMarker>
                            );
                        })}
                    </MapContainer>
                </div>
                <div className="mt-4 flex items-center justify-center gap-6 text-sm">
                    <div className="flex items-center gap-2">
                        <div className="w-4 h-4 rounded-full bg-green-500" />
                        <span>Excellent (75+)</span>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="w-4 h-4 rounded-full bg-blue-500" />
                        <span>Bon (60-74)</span>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="w-4 h-4 rounded-full bg-yellow-500" />
                        <span>Moyen (40-59)</span>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="w-4 h-4 rounded-full bg-red-500" />
                        <span>Faible (0-39)</span>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
