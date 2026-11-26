@php use App\Support\Export\Exporteur; @endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>États financiers — {{ $entreprise->raison_sociale }}</title>
    <style>
        @page { margin: 16mm 14mm 18mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1b2236; }
        .entete { border-bottom: 2px solid #1b2236; padding-bottom: 6px; margin-bottom: 10px; }
        .entete .societe { font-size: 12px; font-weight: bold; }
        .entete .infos { color: #52514e; margin-top: 2px; }
        h1 { font-size: 13px; text-align: center; margin: 10px 0 2px; text-transform: uppercase; letter-spacing: .5px; }
        .sous-titre { text-align: center; color: #52514e; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { border-top: 1px solid #1b2236; border-bottom: 1px solid #1b2236; padding: 4px; text-align: left; font-size: 8.5px; }
        td { padding: 3px 4px; border-bottom: 1px solid #eceef4; }
        .m { text-align: right; white-space: nowrap; width: 18%; }
        .note { text-align: center; width: 7%; }
        .neg { color: #b91c1c; }
        tr.n0 td { font-weight: bold; text-transform: uppercase; padding-top: 7px; }
        tr.n1 td.lib { padding-left: 10px; }
        tr.n2 td.lib { padding-left: 22px; }
        tr.gras td { font-weight: bold; }
        tr.total td { border-top: 1px solid #1b2236; }
        .saut { page-break-after: always; }
        .couverture { text-align: center; padding-top: 220px; }
        .couverture .titre { font-size: 22px; font-weight: bold; margin-bottom: 12px; }
        .pied { position: fixed; bottom: -12mm; left: 0; right: 0; color: #9aa2b8; font-size: 7px; text-align: center; }
    </style>
</head>
<body>
@if($couverture)
    <div class="couverture saut">
        <div class="titre">ÉTATS FINANCIERS</div>
        <div style="font-size: 14px; font-weight: bold;">{{ $entreprise->raison_sociale }}</div>
        @if($entreprise->matricule_fiscal)<div>Matricule fiscal : {{ $entreprise->matricule_fiscal }}</div>@endif
        @if($entreprise->adresse)<div>{{ $entreprise->adresse }}{{ $entreprise->ville ? ', '.$entreprise->ville : '' }}</div>@endif
        <div style="margin-top: 24px;">Exercice clos le {{ $exercice->date_fin->format('d/m/Y') }}</div>
        <div style="margin-top: 6px; color: #52514e;">Système comptable des entreprises (loi n° 96-112)</div>
    </div>
@endif

@foreach($etats as $etat)
    <div class="{{ $loop->last ? '' : 'saut' }}">
        <div class="entete">
            <div class="societe">{{ $entreprise->raison_sociale }}</div>
            <div class="infos">
                @if($entreprise->matricule_fiscal)MF : {{ $entreprise->matricule_fiscal }} — @endif
                Exercice clos le {{ $exercice->date_fin->format('d/m/Y') }}
            </div>
        </div>
        <h1>{{ $etat['titre'] }}</h1>
        <div class="sous-titre">(Montants exprimés en dinars tunisiens)</div>
        <table>
            <thead>
            <tr>
                <th>Rubriques</th>
                <th class="note">Notes</th>
                <th class="m">{{ $etat['donnees']['exercice'] }}</th>
                <th class="m">{{ $etat['donnees']['exercice_precedent'] ?? '—' }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($etat['donnees']['lignes'] as $l)
                <tr class="n{{ $l['niveau'] }} {{ $l['gras'] ? 'gras' : '' }} {{ $l['type'] === 'total' ? 'total' : '' }}">
                    <td class="lib">{{ $l['libelle'] }}</td>
                    <td class="note">{{ $l['note'] }}</td>
                    <td class="m {{ str_starts_with((string) $l['n'], '-') ? 'neg' : '' }}">{{ $l['type'] === 'titre' ? '' : Exporteur::montant($l['n']) }}</td>
                    <td class="m {{ str_starts_with((string) $l['n1'], '-') ? 'neg' : '' }}">{{ $l['type'] === 'titre' ? '' : Exporteur::montant($l['n1']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endforeach
<div class="pied">{{ $entreprise->raison_sociale }} — édité le {{ now()->format('d/m/Y à H:i') }} par ComptaPro</div>
</body>
</html>
