@php use App\Support\Export\Exporteur; @endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Attestation de salaire {{ $annee }}</title>
    <style>
        @page { margin: 24mm 20mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1b2236; line-height: 1.6; }
        h1 { font-size: 16px; text-align: center; margin: 0 0 24px; }
        table { width: 100%; border-collapse: collapse; margin: 16px 0; }
        td { padding: 5px 6px; border-bottom: 1px solid #eceef4; }
        .m { text-align: right; white-space: nowrap; }
        .signature { margin-top: 40px; text-align: right; }
    </style>
</head>
<body>
<h1>Attestation de salaire</h1>

<p>
    Nous soussignés, <strong>{{ $entreprise->raison_sociale }}</strong> (matricule fiscal {{ $entreprise->matricule_fiscal ?? '—' }}),
    attestons que <strong>{{ $s->nom }} {{ $s->prenom }}</strong>@if($s->cin), titulaire de la CIN n° {{ $s->cin }},@endif
    est employé(e) dans notre entreprise depuis le {{ $s->date_embauche->format('d/m/Y') }}
    @if($s->fonction) en qualité de {{ $s->fonction }}@endif
    @if($s->date_sortie) jusqu'au {{ $s->date_sortie->format('d/m/Y') }}@endif.
</p>

<p>Pour l'année {{ $annee }} ({{ $c['mois'] }} mois de paie validés), les rémunérations versées s'établissent ainsi :</p>

<table>
    <tr><td>Salaire brut</td><td class="m">{{ Exporteur::montant($c['brut']) }} TND</td></tr>
    <tr><td>Retenues CNSS</td><td class="m">{{ Exporteur::montant($c['cot_sal']) }} TND</td></tr>
    <tr><td>Impôt retenu (IRPP et CSS)</td><td class="m">{{ Exporteur::montant(bcadd((string) $c['irpp'], (string) $c['css'], 3)) }} TND</td></tr>
    <tr><td><strong>Net perçu</strong></td><td class="m"><strong>{{ Exporteur::montant($c['net']) }} TND</strong></td></tr>
</table>

<p>Cette attestation est délivrée à l'intéressé(e) pour servir et valoir ce que de droit.</p>

<div class="signature">Fait le {{ now()->format('d/m/Y') }}<br><br>Cachet et signature</div>
</body>
</html>
