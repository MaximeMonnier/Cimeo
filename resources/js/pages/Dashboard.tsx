import AppSidebarLayout from '@/layouts/app-sidebar-layout';

function Dashboard() {
    return (
        <AppSidebarLayout>
            <div className="space-y-4">
                <h2 className="text-2xl font-bold">Bienvenue sur votre Dashboard</h2>
                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <div className="rounded-lg border bg-card p-6 text-card-foreground shadow-sm">
                        <h3 className="text-lg font-semibold">Entreprises</h3>
                        <p className="text-muted-foreground">Gérez vos entreprises</p>
                    </div>
                    <div className="rounded-lg border bg-card p-6 text-card-foreground shadow-sm">
                        <h3 className="text-lg font-semibold">Annonces</h3>
                        <p className="text-muted-foreground">Consultez les annonces BODACC</p>
                    </div>
                    <div className="rounded-lg border bg-card p-6 text-card-foreground shadow-sm">
                        <h3 className="text-lg font-semibold">Statistiques</h3>
                        <p className="text-muted-foreground">Visualisez vos données</p>
                    </div>
                </div>
            </div>
        </AppSidebarLayout>
    );
}

export default Dashboard;
