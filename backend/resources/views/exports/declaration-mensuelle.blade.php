@php
    use App\Support\Export\Exporteur;
    $sections = ['retenue' => 'Retenues à la source', 'tva' => 'Taxe sur la valeur ajoutée', 'taxe' => 'Autres taxes'];
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Déclaration mensuelle {{ $d->mois }}/{{ $d->annee }}</title>
    <style>
        @page { margin: 16mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1b2236; }
        h1 { font-size: 15px; margin: 0; }
        .muted { color: #6b7286; }
        .bloc { border: 1px solid #b9c5e8; padding: 6px 8px; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #e8efff; text-align: left; padding: 4px; border-bottom: 1px solid #b9c5e8; }
        td { padding: 3px 4px; border-bottom: 1px solid #eceef4; }
        .m { text-align: right; white-space: nowrap; }
        tr.section td { background: #f3f4f8; font-weight: bold; }
        tr.total td { font-weight: bold; border-top: 1px solid #1b2236; }
        .alerte { color: #b45309; font-weight: bold; }
    </style>
</head>
<body>
<h1>Déclaration mensuelle des impôts — {{ $mois[$d->mois - 1] }} {{ $d->annee }}</h1>
<div class="muted">{{ $d->type === 'rectificative' ? 'Déclaration rectificative n° '.$d->version : 'Déclaration principale' }}
    @if($d->statut === 'brouillon') — <span class="alerte">BROUILLON</span>@endif
    @if($d->deposee_le) — déposée le {{ $d->deposee_le->format('d/m/Y') }} {{ $d->reference_depot ? '(réf. '.$d->reference_depot.')' : '' }}@endif
</div>
<div class="bloc">
    <strong>{{ $entreprise->raison_sociale }}</strong> — matricule fiscal {{ $entreprise->matricule_fiscal ?? '—' }}<br>
    {{ $entreprise->adresse ?? '' }} {{ $entreprise->ville ?? '' }}
</div>

<table>
    <thead><tr><th>Code</th><th>Rubrique</th><th class="m">Assiette</th><th class="m">Taux</th><th class="m">Montant</th></tr></thead>
    <tbody>
    @foreach($sections as $cle => $titre)
        @php $lignes = $d->lignes->where('section', $cle); @endphp
        @if($lignes->isNotEmpty())
            <tr class="section"><td colspan="5">{{ $titre }}</td></tr>
            @foreach($lignes as $l)
                <tr>
                    <td>{{ $l->code_rapport ?? $l->code }}</td>
                    <td>{{ $l->libelle }}</td>
                    <td class="m">{{ (float) $l->assiette ? Exporteur::montant($l->assiette) : '' }}</td>
                    <td class="m">{{ $l->taux !== null ? rtrim(rtrim((string) $l->taux, '0'), '.').' %' : '' }}</td>
                    <td class="m">{{ Exporteur::montant($l->montant) }}</td>
                </tr>
            @endforeach
        @endif
    @endforeach
    <tr class="total"><td colspan="4">Total des retenues à la source</td><td class="m">{{ Exporteur::montant($d->total_retenues) }}</td></tr>
    <tr><td colspan="4">Crédit de TVA du mois précédent imputé</td><td class="m">{{ Exporteur::montant($d->credit_tva_anterieur) }}</td></tr>
    <tr class="total"><td colspan="4">TVA due</td><td class="m">{{ Exporteur::montant($d->tva_due) }}</td></tr>
    <tr><td colspan="4">Crédit de TVA à reporter</td><td class="m">{{ Exporteur::montant($d->credit_tva_reporte) }}</td></tr>
    <tr class="total"><td colspan="4">Total des autres taxes</td><td class="m">{{ Exporteur::montant($d->total_taxes) }}</td></tr>
    <tr class="total"><td colspan="4">TOTAL À PAYER</td><td class="m">{{ Exporteur::montant($d->total_a_payer) }} TND</td></tr>
    </tbody>
</table>
<p class="muted" style="margin-top: 10px">Document de travail établi à partir de la comptabilité et de la paie ; le dépôt se fait sur le portail de l’administration fiscale.</p>
</body>
</html>
