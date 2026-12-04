<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('planning_check.print_title', ['magasin' => $magasin['nom'], 'date' => $validation->date_cible]) }}</title>
        {{-- Feuille servie avec le nonce CSP de la requête : aucun attribut de style en ligne, aucun script. --}}
        <style nonce="{{ csp_nonce() }}">
            @page { size: A4; margin: 15mm; }
            body { font-family: sans-serif; font-size: 11pt; color: #000; background: #fff; margin: 1.5rem; }
            h1 { font-size: 16pt; margin: 0 0 .25rem; }
            p { margin: .25rem 0; }
            table { border-collapse: collapse; width: 100%; margin-top: 1rem; }
            th, td { border: 1px solid #444; padding: .3rem .5rem; text-align: left; }
            th { background: #eee; }
            .avertissement { border: 2px solid #000; padding: .4rem .6rem; margin-top: .75rem; font-weight: bold; }
            .aide { margin-top: 1rem; color: #555; }
            @media print { .aide { display: none; } body { margin: 0; } }
        </style>
    </head>
    <body>
        <h1>{{ __('planning_check.print_heading', ['magasin' => $magasin['nom']]) }}</h1>
        <p>{{ __('planning_check.print_for_day', ['date' => $validation->date_cible]) }}</p>

        @if ($validation->statut === 'confirme')
            <p>{{ __('planning_check.print_confirmed_by', ['nom' => $confirme_par ?? '', 'date' => $confirme_le ?? '']) }}@if ($validation->en_retard) ({{ __('planning_check.late') }})@endif</p>
        @else
            <p class="avertissement">{{ __('planning_check.print_not_confirmed') }}</p>
        @endif

        @if ($modifie)
            <p class="avertissement">{{ __('planning_check.print_changed') }}</p>
        @endif

        @if ($shifts === [])
            <p>{{ __('planning_check.no_shift') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ __('planning_check.col_employee') }}</th>
                        <th scope="col">{{ __('planning_check.col_type') }}</th>
                        <th scope="col">{{ __('planning_check.col_start') }}</th>
                        <th scope="col">{{ __('planning_check.col_end') }}</th>
                        <th scope="col">{{ __('planning_check.col_break') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($shifts as $shift)
                        <tr>
                            <td>{{ $shift['employe'] }}</td>
                            <td>{{ $shift['type'] ?? '' }}</td>
                            <td>{{ $shift['debut'] }}</td>
                            <td>{{ $shift['fin'] }}@if ($shift['fin_lendemain']) {{ __('planning_check.next_day') }}@endif</td>
                            <td>{{ $shift['pause_minutes'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="aide">{{ __('planning_check.print_help') }}</p>
    </body>
</html>
