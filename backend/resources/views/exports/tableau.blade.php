@php use App\Support\Export\Exporteur; @endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $t->titre }}</title>
    <style>
        @page { margin: 18mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #1b2236; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        .sous-titre { color: #6b7286; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #e8efff; text-align: left; padding: 4px; border-bottom: 1px solid #b9c5e8; }
        td { padding: 3px 4px; border-bottom: 1px solid #eceef4; }
        .m { text-align: right; white-space: nowrap; }
        .neg { color: #dc2626; }
        tr.titre td { background: #f3f4f8; font-weight: bold; }
        tr.total td { font-weight: bold; border-top: 1px solid #1b2236; }
        .pied { position: fixed; bottom: -10mm; left: 0; right: 0; color: #9aa2b8; font-size: 7px; }
    </style>
</head>
<body>
<h1>{{ $t->titre }}</h1>
<div class="sous-titre">{{ $t->sousTitre }}</div>
<table>
    <thead>
    <tr>
        @foreach($t->colonnes as $c)
            <th class="{{ ($c['type'] ?? '') === 'montant' ? 'm' : '' }}">{{ $c['libelle'] }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @foreach($t->lignes as $ligne)
        <tr class="{{ $ligne['_style'] ?? '' }}">
            @foreach($t->colonnes as $c)
                @php $v = $ligne[$c['cle']] ?? null; @endphp
                @if(($c['type'] ?? '') === 'montant')
                    <td class="m {{ str_starts_with((string) $v, '-') ? 'neg' : '' }}">{{ Exporteur::montant($v) }}</td>
                @else
                    <td>{{ $v }}</td>
                @endif
            @endforeach
        </tr>
    @endforeach
    @if($t->totaux)
        <tr class="total">
            @foreach($t->colonnes as $c)
                @php $v = $t->totaux[$c['cle']] ?? null; @endphp
                <td class="{{ ($c['type'] ?? '') === 'montant' ? 'm' : '' }}">{{ ($c['type'] ?? '') === 'montant' ? Exporteur::montant($v) : $v }}</td>
            @endforeach
        </tr>
    @endif
    </tbody>
</table>
<div class="pied">ComptaPro — édité le {{ now()->format('d/m/Y H:i') }}</div>
</body>
</html>
