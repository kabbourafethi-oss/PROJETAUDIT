@php use App\Support\Export\Exporteur; @endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Certificat de retenue d'impôt {{ $annee }}</title>
    <style>
        @page { margin: 20mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1b2236; }
        h1 { font-size: 15px; text-align: center; margin: 0 0 4px; }
        .centre { text-align: center; color: #6b7286; margin-bottom: 16px; }
        .bloc { border: 1px solid #b9c5e8; padding: 8px 10px; margin-bottom: 10px; }
        .titre { font-weight: bold; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 5px 6px; border-bottom: 1px solid #eceef4; text-align: left; }
        .m { text-align: right; white-space: nowrap; }
        tr.total td { font-weight: bold; border-top: 1px solid #1b2236; }
        .signature { margin-top: 30px; text-align: right; }
        .note { margin-top: 14px; color: #6b7286; font-size: 8px; }
    </style>
</head>
<body>
<h1>Certificat de retenue d'impôt sur le revenu</h1>
<div class="centre">Traitements et salaires — année {{ $annee }}</div>

<div class="bloc">
    <div class="titre">Employeur (payeur)</div>
    {{ $entreprise->raison_sociale }}<br>
    Matricule fiscal : {{ $entreprise->matricule_fiscal ?? '—' }}<br>
    {{ $entreprise->adresse ?? '' }} {{ $entreprise->ville ?? '' }}
</div>

<div class="bloc">
    <div class="titre">Bénéficiaire</div>
    {{ $s->nom }} {{ $s->prenom }} — CIN : {{ $s->cin ?? '—' }}<br>
    Matricule : {{ $s->matricule }} · Situation : {{ $s->chef_famille ? 'chef de famille' : 'non chef de famille' }}, {{ $s->enfants_charge }} enfant(s) à charge<br>
    Période : {{ $c['mois'] > 0 ? $mois[$c['premier_mois'] - 1].' à '.$mois[$c['dernier_mois'] - 1] : 'aucun bulletin validé' }} ({{ $c['mois'] }} mois)
</div>

<table>
    <tr><th>Élément</th><th class="m">Montant (TND)</th></tr>
    <tr><td>Revenu brut</td><td class="m">{{ Exporteur::montant($c['brut']) }}</td></tr>
    <tr><td>Retenues sociales (CNSS)</td><td class="m">{{ Exporteur::montant($c['cot_sal']) }}</td></tr>
    <tr><td>Revenu net imposable</td><td class="m">{{ Exporteur::montant($c['imposable']) }}</td></tr>
    <tr class="total"><td>Impôt sur le revenu retenu à la source (IRPP)</td><td class="m">{{ Exporteur::montant($c['irpp']) }}</td></tr>
    <tr><td>Contribution sociale de solidarité retenue</td><td class="m">{{ Exporteur::montant($c['css']) }}</td></tr>
    <tr><td>Net servi</td><td class="m">{{ Exporteur::montant($c['net']) }}</td></tr>
</table>

<div class="signature">Fait le {{ now()->format('d/m/Y') }}<br><br>Cachet et signature de l'employeur</div>
<div class="note">Montants établis à partir des bulletins de paie validés de l'année. Modèle de présentation à vérifier par rapport au formulaire officiel en vigueur.</div>
</body>
</html>
