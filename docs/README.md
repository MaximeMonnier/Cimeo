# 📚 DOCUMENTATION M&A PLATFORM

Bienvenue dans la documentation de la plateforme M&A!

## 🗂️ Index des Documents

### 🚀 Enrichissement de Données

**[ENRICHMENT_API.md](ENRICHMENT_API.md)** - Documentation complète de l'API d'enrichissement
- Vue d'ensemble du système
- Endpoints et schémas de données
- Composants frontend
- Implémentation technique
- Guide de dépannage

**[.claude/DATA_ENRICHMENT_PLAN.md](../.claude/DATA_ENRICHMENT_PLAN.md)** - Plan stratégique d'enrichissement
- Architecture complète
- 6 sources de données
- Plan d'exécution détaillé
- Workflows d'enrichissement
- Statut d'implémentation (mis à jour 2025-12-07)

**[.claude/CHANGELOG-2025-12-07.md](../.claude/CHANGELOG-2025-12-07.md)** - Dernières modifications
- Nouveautés du 2025-12-07
- Corrections de bugs
- Fichiers créés/modifiés
- Métriques de développement

### 📖 BODACC

**[USAGE_GUIDE_BODACC.md](../USAGE_GUIDE_BODACC.md)** - Guide d'utilisation BODACC
- Scanner les annonces
- Commandes disponibles
- Configuration

### 🔧 Référence Technique

**[TECHNICAL_REFERENCE.md](../TECHNICAL_REFERENCE.md)** - Référence technique générale

## 🎯 Démarrage Rapide

### Voir les données enrichies

1. **Accéder à une entreprise**
   ```
   http://localhost:8080/entreprise/{SIREN}
   ```

2. **API directe**
   ```bash
   curl http://localhost:8080/api/companies/{ID}/enrichment | jq
   ```

3. **Vérifier l'enrichissement en cours**
   ```bash
   docker exec laravel-inertia-app tail -f /tmp/annuaire_enrichment.log
   ```

### Commandes d'enrichissement

```bash
# Enrichissement Annuaire (en cours: 18%)
php artisan enrich:annuaire

# Enrichissement Legifrance
php artisan enrich:legifrance

# Enrichissement BOAMP
php artisan enrich:boamp

# Scanner BODACC
php artisan bodacc:scan --days=7
```

## 📊 Statut Actuel

### Backend
- ✅ Migrations créées (8 tables)
- ✅ API endpoint `/api/companies/{company}/enrichment`
- ✅ Relations Eloquent configurées
- ✅ 3 sources d'enrichissement actives
- 🔄 Enrichissement en cours (18% complété)

### Frontend
- ✅ 4 composants React créés
- ✅ Intégration dans EntrepriseDetails
- ✅ shadcn/ui components installés
- ✅ 100% prêt pour affichage des données

### Données
- **Total entreprises:** 6,884
- **Enrichies:** 1,270 (18%)
- **Sources actives:** Annuaire, Legifrance, BOAMP
- **Sources à venir:** Pappers, Infogreffe

## 🎨 Composants Frontend

### DifficultyReasonsCard
Affiche les raisons des difficultés avec icônes, badges de confiance, et citations sources.

**Fichier:** `resources/js/components/entreprise-details/DifficultyReasonsCard.tsx`

### ProcedureTimelineCard
Timeline verticale des événements juridiques avec design élégant.

**Fichier:** `resources/js/components/entreprise-details/ProcedureTimelineCard.tsx`

### FinancialDataCard
Métriques financières avec tendances et historique sur 3 ans.

**Fichier:** `resources/js/components/entreprise-details/FinancialDataCard.tsx`

### OfficersListCard
Liste des dirigeants et administrateurs actifs avec badges de rôle.

**Fichier:** `resources/js/components/entreprise-details/OfficersListCard.tsx`

## 🔍 Recherche dans la Documentation

### Je veux...

**...comprendre l'architecture d'enrichissement**
→ Lire [DATA_ENRICHMENT_PLAN.md](../.claude/DATA_ENRICHMENT_PLAN.md)

**...utiliser l'API d'enrichissement**
→ Consulter [ENRICHMENT_API.md](ENRICHMENT_API.md)

**...voir les derniers changements**
→ Vérifier [CHANGELOG-2025-12-07.md](../.claude/CHANGELOG-2025-12-07.md)

**...scanner les annonces BODACC**
→ Suivre [USAGE_GUIDE_BODACC.md](../USAGE_GUIDE_BODACC.md)

**...déboguer une erreur**
→ Section "Dépannage" dans [ENRICHMENT_API.md](ENRICHMENT_API.md)

## 📈 Progression

```
Phase 1: Foundation ████████████████████ 100%
Phase 2: API Connectors ████████████░░░░  65%
Phase 3: Orchestration ████████████████████ 100%
Phase 4: Commands ████████████░░░░  70%
Phase 5: Frontend ████████████████████ 100%

Overall: ████████████░░░░  60%
```

## 🚧 En Cours

- Enrichissement des 6,884 entreprises (18% fait)
- Parsing des jugements Legifrance
- Extraction des données BOAMP
- Population des tables enrichies

## 📋 Prochaines Étapes

1. Compléter l'enrichissement actuel (82% restant)
2. Implémenter Pappers connector
3. Implémenter Infogreffe scraper
4. Créer le calculateur de valorisation
5. Dashboard analytics
6. Tests automatisés

## 🆘 Support

### Problèmes courants

**Q: L'API retourne des données vides**
A: Normal - l'enrichissement est en cours (18%). Les composants s'afficheront automatiquement quand les données seront disponibles.

**Q: Erreur 500 sur l'endpoint**
A: Vérifier les logs Laravel. Les mappings de colonnes ont été corrigés le 2025-12-07.

**Q: Les composants ne s'affichent pas**
A: C'est normal - le rendu est conditionnel. Les composants n'apparaissent que si des données existent.

### Logs utiles

```bash
# Laravel logs
docker exec laravel-inertia-app tail -100 storage/logs/laravel.log

# Enrichissement Annuaire
tail -f /tmp/annuaire_enrichment.log

# Enrichissement Legifrance
tail -f /tmp/legifrance_enrichment.log

# Enrichissement BOAMP
tail -f /tmp/boamp_enrichment.log
```

## 🔗 Liens Rapides

- **Migrations:** `database/migrations/2025_12_07_*`
- **Contrôleur API:** `app/Http/Controllers/Company/CompanyEnrichmentController.php`
- **Composants React:** `resources/js/components/entreprise-details/`
- **Routes:** `routes/company.php` (ligne 11)
- **Modèle Company:** `app/Models/Company.php`

---

**Dernière mise à jour:** 2025-12-07
**Version:** 1.0
**Mainteneur:** Équipe M&A Platform
