@php
    use App\Support\Export\Exporteur;
    $s = $b->salarie;
    $mois = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'][$b->mois - 1];
    $lignes = $b->lignes->where('imprimable', true);
    $salariales = $lignes->whereIn('sens', ['gain', 'retenue', 'info']);
    $patronales = $lignes->where('sens', 'patronal');
    $nb = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 4, ',', ' '), '0'), ',');
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Bulletin de paie {{ $mois }} {{ $b->annee }}</title>
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #1b2236; }
        h1 { font-size: 14px; margin: 0; }
        .entete { width: 100%; margin-bottom: 8px; }
        .entete td { vertical-align: top; padding: 0; }
        .bloc { border: 1px solid #b9c5e8; padding: 6px 8px; }
        .muted { color: #6b7286; }
        table.lignes { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.lignes th { background: #e8efff; padding: 4px; border-bottom: 1px solid #b9c5e8; text-align: left; }
        table.lignes td { padding: 3px 4px; border-bottom: 1px solid #eceef4; }
        .m { text-align: right; white-space: nowrap; }
        tr.info td { background: #f3f4f8; font-weight: bold; }
        .net { margin-top: 8px; text-align: right; font-size: 12px; font-weight: bold; }
        .net span { border: 2px solid #1b2236; padding: 4px 10px; }
        .brouillon { color: #b45309; font-weight: bold; }
        h2 { font-size: 10px; margin: 12px 0 0; }
    </style>
</head>
<body>
<table class="entete">
    <tr>
        <td style="width: 50%">
            <h1>Bulletin de paie</h1>
            <div class="muted">Période : {{ $mois }} {{ $b->annee }}</div>
            @if(! $b->estValide())<div class="brouillon">BROUILLON — non validé</div>@endif
            <div class="bloc" style="margin-top: 6px">
                <strong>{{ $entreprise->raison_sociale }}</strong><br>
                Matricule fiscal : {{ $entreprise->matricule_fiscal ?? '—' }}<br>
                {{ $entreprise->adresse ?? '' }} {{ $entreprise->ville ?? '' }}
            </div>
        </td>
        <td style="width: 50%; padding-left: 10px">
            <div class="bloc">
                <strong>{{ $s?->nom }} {{ $s?->prenom }}</strong> — matricule {{ $s?->matricule }}<br>
                Fonction : {{ $s?->fonction ?? '—' }} · Qualification : {{ $s?->qualification ?? '—' }}<br>
                CIN : {{ $s?->cin ?? '—' }} · CNSS : {{ $s?->matricule_cnss ?? '—' }}<br>
                Embauche : {{ $s?->date_embauche?->format('d/m/Y') }} · Régime : {{ $s?->regime }}<br>
                Situation : {{ $s?->chef_famille ? 'chef de famille' : 'non chef de famille' }}, {{ $s?->enfants_charge }} enfant(s) à charge
            </div>
        </td>
    </tr>
</table>

<table class="lignes">
    <thead>
    <tr>
        <th>Code</th><th>Rubrique</th><th class="m">Nombre</th><th class="m">Base</th><th class="m">Taux %</th><th class="m">Gains</th><th class="m">Retenues</th>
    </tr>
    </thead>
    <tbody>
    @foreach($salariales as $l)
        <tr class="{{ $l->sens === 'info' ? 'info' : '' }}">
            <td>{{ $l->code }}</td>
            <td>{{ $l->libelle }}</td>
            <td class="m">{{ $nb($l->nombre) }}</td>
            <td class="m">{{ $l->base !== null ? Exporteur::montant($l->base) : '' }}</td>
            <td class="m">{{ $nb($l->taux) }}</td>
            <td class="m">{{ $l->sens === 'gain' || $l->sens === 'info' ? Exporteur::montant($l->montant) : '' }}</td>
            <td class="m">{{ $l->sens === 'retenue' ? Exporteur::montant($l->montant) : '' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="lignes" style="margin-top: 8px">
    <tr>
        <th>Salaire brut</th><th>Cotisations salariales</th><th>Net imposable</th><th>IRPP</th><th>CSS</th>
    </tr>
    <tr>
        <td>{{ Exporteur::montant($b->brut) }}</td>
        <td>{{ Exporteur::montant($b->cot_sal) }}</td>
        <td>{{ Exporteur::montant($b->imposable) }}</td>
        <td>{{ Exporteur::montant($b->montants['IRPP'] ?? '0') }}</td>
        <td>{{ Exporteur::montant($b->montants['CSS'] ?? '0') }}</td>
    </tr>
</table>

<div class="net"><span>Net à payer : {{ Exporteur::montant($b->net) }} TND</span></div>

@if($patronales->isNotEmpty())
    <h2>Charges patronales</h2>
    <table class="lignes">
        <thead><tr><th>Rubrique</th><th class="m">Base</th><th class="m">Taux %</th><th class="m">Montant</th></tr></thead>
        <tbody>
        @foreach($patronales as $l)
            <tr><td>{{ $l->libelle }}</td><td class="m">{{ $l->base !== null ? Exporteur::montant($l->base) : '' }}</td><td class="m">{{ $nb($l->taux) }}</td><td class="m">{{ Exporteur::montant($l->montant) }}</td></tr>
        @endforeach
        <tr class="info"><td colspan="3">Total charges patronales</td><td class="m">{{ Exporteur::montant($b->cot_pat) }}</td></tr>
        </tbody>
    </table>
@endif
</body>
</html>
