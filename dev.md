# 🛠️ IMMO-ARTZ Development Guide

Plateforme immobilière premium pour le marché camerounais (Vente & Agence).

---

## 📋 Table des Matières

1. [Vue d'ensemble du modèle](#vue-densemble)
2. [Fonctionnalités manquantes](#fonctionnalités-manquantes)
3. [Amélioration UI/UX](#amélioration-uiux)
4. [Architecture technique](#architecture-technique)
5. [Monitoring & DevOps](#monitoring--devops)
6. [Feuille de route (Roadmap)](#feuille-de-route)

---

## 🎯 Vue d'ensemble

**Modèle économique**: Transaction / Agence immobilière / Diffusion catalogue

**Valeur clé**: Génération de leads qualifiés, sécurité juridique, suivi commercial

**Goulot d'étranglement actuel**: 
- Absence de prise de rendez-vous de visite intégrée
- Pas de paiement paywall automatisé (rotation manuelle mots de passe)
- Pas de CRM pour agents commerciaux

---

## 🚨 Fonctionnalités Manquantes

### 🎯 **P0 - Entonnoir de conversion & Prise de rendez-vous**

#### 1.1 Calendrier de visite intégré
**Priorité**: CRITIQUE

**À implémenter**:
- Calendrier synchronisé hôte-agent
- Acquéreur peut réserver créneau visite directement
- Notifications automatiques (agent + acquéreur)
- Gestion des no-shows

**Spécifications**:
```php
// Laravel Model
class PropertyVisit extends Model {
    protected $fillable = [
        'property_id',
        'agent_id',
        'visitor_id',
        'scheduled_at',
        'status', // pending, confirmed, completed, no_show
        'notes',
    ];

    public function agent() { return $this->belongsTo(User::class); }
    public function visitor() { return $this->belongsTo(User::class); }
    public function property() { return $this->belongsTo(Property::class); }
}

// API endpoint
POST /api/v1/properties/{id}/visits/book
  - agent_id (chosen by system based on availability)
  - scheduled_at
  - visitor_email
  → Crée visit + envoie notif agent + calendrier invitation

// Webhook SMS
Event: visit_scheduled → SMS agent: "Visite prévue {property} à {time}"
Event: visit_confirm → SMS visitor: "Confirmation visite à {address}, {time}"
```

**Estimation**: 120h

#### 1.2 Mini-CRM Agent & Pipeline de vente
**Priorité**: CRITIQUE

**À implémenter**:
- Dashboard agent avec prospects en pipeline
- États: Nouveau contact → Visite planifiée → Visite effectuée → Offre déposée → Compromis
- Historique interactions (emails, appels, visites)

**Spécifications**:
```php
// Laravel Model
class PropertyProspect extends Model {
    protected $fillable = [
        'property_id',
        'agent_id',
        'visitor_email',
        'status', // new, visit_scheduled, visited, offer_pending, compromise
        'notes',
        'last_interaction',
    ];

    public function agent() { return $this->belongsTo(User::class, 'agent_id'); }
    public function property() { return $this->belongsTo(Property::class); }
    public function visits() { return $this->hasMany(PropertyVisit::class); }
}

// API endpoints
GET  /api/v1/agents/me/pipeline          # Vue pipeline complet
GET  /api/v1/agents/me/prospects         # Tous mes prospects
POST /api/v1/prospects/{id}/next-stage   # Avancer dans pipeline
GET  /api/v1/agents/me/stats             # KPI: visites/jour, taux conversion
```

**Dashboard vue**:
```typescript
// React component
<PipelineView
  columns={[
    { title: 'Nouveau', prospects: prospects.filter(p => p.status === 'new') },
    { title: 'Visite planifiée', prospects: ... },
    { title: 'Visite effectuée', prospects: ... },
    { title: 'Offre en cours', prospects: ... },
    { title: 'Compromis', prospects: ... },
  ]}
  onCardClick={(prospect) => showProspectDetails(prospect)}
/>
```

**Estimation**: 150h

---

### 💰 **P0 - Automatisation du Paywall / Paiement PDF**

#### 2.1 Paiement intégré (Stripe/Orange Money)
**Priorité**: CRITIQUE

**À implémenter**:
- Remplacer rotation manuelle mot de passe par paiement direct
- Génération URL signée temporaire (24h ou accès immédiat)
- Suivi des revenus par propriétaire

**Spécifications**:
```php
// Laravel Model
class CatalogAccess extends Model {
    protected $fillable = [
        'user_id',
        'payment_method', // 'stripe', 'orange_money'
        'status', // 'pending', 'completed', 'failed'
        'amount', // 2000 FCFA
        'download_count',
        'expires_at',
        'signed_url',
    ];

    public function user() { return $this->belongsTo(User::class); }

    // Générer URL signée 24h
    public function generateSignedUrl() {
        $this->signed_url = URL::temporarySignedRoute(
            'catalog.download.signed',
            now()->addDay(),
            ['access_id' => $this->id]
        );
        $this->save();
        return $this->signed_url;
    }
}

// API endpoints
POST   /api/v1/catalog/purchase           # Initier paiement
GET    /api/v1/catalog/verify-access      # Vérifier accès client
GET    /api/v1/catalog/download/signed    # Télécharger PDF (route signée)

// Webhook Stripe
Event: charge.succeeded → generateSignedUrl() + email PDF link
```

**Flux paiement**:
```
Client clique "Télécharger PDF"
  → Redirection vers /catalog/purchase
  → Session Stripe créée
  → Paiement 2000 FCFA
  → Webhook validation
  → URL signée + email imédiatement
  → PDF disponible 24h
```

**Estimation**: 100h (Stripe) + 50h (Orange Money)

---

### 📐 **P1 - Fiche Technique Approfondie & Diagnostics**

#### 3.1 Espace documentaire & Diagnostics légaux
**Priorité**: HAUTE

**À implémenter**:
- Onglet téléchargeable avec docs juridiques
- DPE (diagnostic performance énergétique)
- Plan de masse, cadastre
- Taxe foncière, charges copropriété

**Spécifications**:
```php
// Laravel Model
class PropertyDiagnostics extends Model {
    protected $fillable = [
        'property_id',
        'dpe_rating',        // A-G scale
        'dpe_document',      // PDF storage
        'cadastre_plan',     // PDF
        'floor_plan',        // Image
        'property_tax',      // amount
        'copropriety_fees',  // annual
        'documents',         // JSON array of files
    ];

    public function property() { return $this->belongsTo(Property::class); }
}

// API endpoint
GET /api/v1/properties/{id}/diagnostics
  → Retourne tous les documents téléchargeables

// Frontend composant
<DiagnosticsSection property={property}>
  <DiagnosticFile label="DPE" file={dpe_document} />
  <DiagnosticFile label="Plan Cadastre" file={cadastre_plan} />
  <TaxInfo property_tax={property_tax} copropriety={copropriety_fees} />
</DiagnosticsSection>
```

**Estimation**: 80h

#### 3.2 Simulateur financier d'emprunt
**Priorité**: HAUTE

**À implémenter**:
- Calculatrice de mensualités intégrée
- Paramètres: apport + taux + durée
- Affichage coût total + intérêts

**Spécifications**:
```typescript
// React component
<MortgageCalculator property={property}>
  <Input label="Apport (%)" onChange={(apport) => calculate()} />
  <Input label="Taux d'intérêt (% / an)" defaultValue={3.5} />
  <Input label="Durée (ans)" defaultValue={20} />
  
  <Results>
    Mensualité: {monthly_payment} FCFA
    Coût total: {total_cost} FCFA
    Intérêts: {total_interest} FCFA
  </Results>
</MortgageCalculator>

// Formula
monthly_payment = (principal * (rate/12) * (1 + rate/12)^n) / ((1 + rate/12)^n - 1)
```

**Estimation**: 40h

---

### 📍 **P2 - Visite Virtuelle & Géomarketing**

#### 4.1 Visite 360° (Matterport ou panoramique)
**Priorité**: MOYENNE

**À implémenter**:
- Support Matterport embed
- Ou lecteur panoramique 360° maison
- Fullscreen mode

**Spécifications**:
```typescript
// React component
<VirtualTour property={property}>
  {property.matterport_url ? (
    <MatterportEmbed url={property.matterport_url} />
  ) : (
    <Panoramic360Viewer images={property.panoramic_images} />
  )}
  <FullscreenButton />
</VirtualTour>

// Database
class Property extends Model {
    protected $fillable = [
        // ...
        'matterport_url',      // embed URL
        'panoramic_images',    // JSON array of panoramic images
        'has_virtual_tour',    // boolean
    ];
}
```

**Estimation**: 70h

#### 4.2 Données de quartier enrichies (Leaflet)
**Priorité**: MOYENNE

**À implémenter**:
- Points d'intérêt: écoles, transports, commerces
- Temps de trajet jusqu'à lieu d'intérêt
- Couches de densité (pollution, bruit)

**Spécifications**:
```typescript
// Leaflet Map enrichie
<PropertyMap property={property}>
  <PropertyMarker lat={property.latitude} lng={property.longitude} />
  
  // Points d'intérêt
  {pois.map(poi => (
    <Marker 
      position={poi.coords}
      icon={poi.icon}  // école, transport, etc
      popup={`${poi.name} - ${poi.distance_km} km`}
    />
  ))}
  
  // Route matrix: temps vers écoles/gares
  <RouteMatrix destinations={['École X', 'Gare Y']} />
</PropertyMap>

// API backend
GET /api/v1/properties/{id}/nearby-pois
  → [{ type: 'school', name: 'Lycée XYZ', distance: 0.5 }]

GET /api/v1/properties/{id}/routes
  ?destinations=school,hospital,metro
  → [{ destination: 'school', travel_time: 15 }]
```

**Estimation**: 90h

#### 4.3 Espace Propriétaire / Vendeur Dashboard
**Priorité**: MOYENNE

**À implémenter**:
- Vue statistiques propriétaire
- Nombre vues, PDF téléchargés
- Retours agents, visites effectuées

**Spécifications**:
```php
// Laravel endpoint
GET /api/v1/my-properties/{id}/stats
  {
    "total_views": 245,
    "pdf_downloads": 12,
    "visits_scheduled": 3,
    "visits_completed": 1,
    "leads_by_agent": [
      { "agent_name": "Jean", "contact_count": 5 }
    ],
    "inquiry_days": [ { "date": "2026-10-10", "inquiries": 8 } ]
  }
```

**Dashboard React**:
```typescript
<OwnerDashboard property={property}>
  <StatCard title="Vues" value={245} trend="+15%" />
  <StatCard title="PDF téléchargés" value={12} />
  <VisitsTimeline visits={visits} />
  <LeadsTable leads={leads} />
</OwnerDashboard>
```

**Estimation**: 80h

---

## 🎨 Amélioration UI/UX

### 1. Refonte page détail propriété

**Actuel**: Fiche basique

**À faire**:
- Hero image grande + lightbox galerie
- Bento grid photos (5 photos principales)
- Section diagnostics prominent
- Calculatrice emprunt inline
- Visites 360° intégrées

**Estimation**: 60h

### 2. Amélioration page recherche

**À faire**:
- Filtres avancés (budget, surface, type)
- Map interactif (split view)
- Sauvegarde recherches favorites
- Partage filtres via URL

**Estimation**: 50h

### 3. Design agent / CRM dashboard

**À faire**:
- Pipeline Kanban (drag & drop)
- Stats KPI (visites/jour, conversion)
- Calendrier visites
- Notifications in-app

**Estimation**: 80h

---

## 🏗️ Architecture Technique

### Stack actuelle
```
Frontend:  React 18.2 + TypeScript + Vite + Tailwind v3 + Radix UI
Backend:   Laravel 13 + Sanctum + MySQL
Infra:     Standard Laravel (nginx + PHP-FPM)
PDF:       DomPDF (built-in)
```

### À ajouter
```
Payment:   Stripe API + Orange Money SDK
Maps:      Leaflet + Routing API (OSRM / Google Maps)
Virtual:   Matterport embed + Pannellum (panoramique 360)
CRM:       Task scheduling (Laravel Jobs + Queues)
i18n:      Laravel i18n + frontend i18next
Sentry:    Error tracking
Storage:   AWS S3 ou DigitalOcean Spaces pour documents
```

---

## 📊 Monitoring & DevOps

### A. Sentry Integration

```php
// Laravel
composer require sentry/sentry-laravel

// config/sentry.php
'dsn' => env('SENTRY_LARAVEL_DSN'),
'environment' => env('APP_ENV'),

// Middleware: capture exceptions automatiquement
```

```typescript
// React
import * as Sentry from "@sentry/react";

Sentry.init({
  dsn: process.env.REACT_APP_SENTRY_DSN,
  environment: process.env.NODE_ENV,
});
```

**Estimation**: 10h

### B. Healthcheck & Monitoring

```php
// Laravel route
Route::get('/health', function() {
    $checks = [
        'database' => DB::connection()->getDatabaseName() !== null,
        'mysql_connected' => true,
    ];
    
    return response()->json([
        'status' => array_all($checks) ? 'healthy' : 'degraded',
        'checks' => $checks,
    ]);
});

// Moniteur: Uptime Kuma ping /health/ toutes les minutes
```

**Estimation**: 10h

### C. Backups MySQL automatisés

```bash
#!/bin/bash
# backup_daily.sh
BACKUP_DIR="/backups/immo"
DATE=$(date +%Y%m%d)

mysqldump -u root -p$MYSQL_PASSWORD immo_db | gzip > $BACKUP_DIR/db_$DATE.sql.gz

# Upload à S3
aws s3 cp $BACKUP_DIR/db_$DATE.sql.gz s3://immo-backups/daily/

# Crontab: 0 2 * * * /scripts/backup_daily.sh
```

**Estimation**: 10h

### D. Cleanup tâches (Laravel Jobs)

```php
// app/Jobs/CleanupExpiredData.php
class CleanupExpiredData implements ShouldQueue {
    public function handle() {
        // Supprimer URLs signées expirées
        CatalogAccess::where('expires_at', '<', now())->delete();
        
        // Supprimer visites très anciennes
        PropertyVisit::where('scheduled_at', '<', now()->subMonths(6))
            ->where('status', 'no_show')
            ->delete();
        
        // Purger logs accès
        CatalogAccessLog::where('created_at', '<', now()->subMonths(3))
            ->delete();
    }
}

// config/queue.php: scheduler
// php artisan schedule:run → toutes les heures
// CleanupExpiredData::dispatch() → quotidienne 3h du matin
```

**Estimation**: 15h

### E. Tableau de bord réconciliation paiements

```php
// Laravel admin
Route::get('/admin/reconciliation', function() {
    $paid_purchases = CatalogAccess::where('status', 'completed')->get();
    $stripe_charges = \Stripe\Charge::all(['limit' => 100]);
    
    $discrepancies = [];
    foreach ($paid_purchases as $purchase) {
        $stripe_charge = collect($stripe_charges->data)
            ->firstWhere('metadata.access_id', $purchase->id);
        
        if (!$stripe_charge) {
            $discrepancies[] = [
                'access_id' => $purchase->id,
                'status' => 'missing_in_stripe',
                'amount' => $purchase->amount,
            ];
        }
    }
    
    return view('admin.reconciliation', [
        'discrepancies' => $discrepancies,
        'total_revenue' => $paid_purchases->sum('amount'),
    ]);
});
```

**Estimation**: 25h

---

## 📈 Feuille de route (Roadmap)

### **Phase 1 (Q4 2026 - 12 semaines)**
- [x] Calendrier visites intégré (P0)
- [x] Mini-CRM agent (P0)
- [x] Paiement Stripe paywall (P0)
- [x] Diagnostics documentaires (P1)
- [x] Simulateur emprunt (P1)

**Estimation**: 550h

### **Phase 2 (Q1 2027 - 10 semaines)**
- [ ] Visite 360° Matterport (P2)
- [ ] Enrichissement Leaflet (POIs + routes) (P2)
- [ ] Propriétaire dashboard (P2)
- [ ] Sentry + monitoring (P1)
- [ ] Refonte UI page détail (P1)

**Estimation**: 400h

### **Phase 3 (Q2 2027 - 8 semaines)**
- [ ] Orange Money intégration (P0)
- [ ] Advanced agent CRM stats (P1)
- [ ] Automatisation emailing (P1)
- [ ] DevOps automation (backups, cleanup)

**Estimation**: 250h

### **Phase 4 (Q3 2027+)**
- [ ] Mobile app (React Native)
- [ ] API webhooks pour intégrations tierces
- [ ] Machine learning: recommandations
- [ ] Analytics avancées

---

## 🔗 Ressources & Documentation

### Intégrations externes
- [Stripe API](https://stripe.com/docs/api)
- [Orange Money API](https://developer.orange.com)
- [Matterport Embed](https://support.matterport.com/s/article/Publishing-Embeds)
- [Pannellum 360](https://pannellum.org/)
- [Leaflet Routing Machine](https://www.liedman.net/leaflet-routing-machine/)
- [Sentry Laravel](https://docs.sentry.io/platforms/php/guides/laravel/)

### Code structure
- Models: `app/Models/`
- Controllers: `app/Http/Controllers/Api/`
- Jobs: `app/Jobs/`
- Views: `resources/views/`

---

## 📞 Support & Questions

1. Vérifier `/docs` pour la documentation
2. Consulter issues GitHub
3. Créer issue avec label `dev-guide`

---

**Last updated**: October 13, 2026
**Version**: 1.0
**Status**: Active Development
