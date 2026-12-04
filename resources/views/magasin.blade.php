@component('layouts.app', ['titre' => __('planning_check.store_title', ['magasin' => $magasin['nom']])])
    <h1>{{ __('planning_check.store_title', ['magasin' => $magasin['nom']]) }}</h1>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    @endif

    <p><a href="{{ route('bundle.planning-check.index') }}">{{ __('planning_check.back') }}</a>
        @if ($peut_regler)
            · <a href="{{ route('bundle.planning-check.settings', $magasin['id']) }}">{{ __('planning_check.settings') }}</a>
        @endif
    </p>

    <h2>{{ __('planning_check.tomorrow', ['date' => $date]) }}</h2>

    @if (! $reglages['actif'])
        <p>{{ __('planning_check.status_inactif') }}</p>
    @else
        <p>{{ __('planning_check.deadline_hint', ['heure' => $reglages['heure_limite']]) }}</p>
        <p>
            {{ __('planning_check.col_status') }} :
            <strong>{{ __('planning_check.status_'.($validation === null ? 'aucun' : $validation->statut)) }}</strong>
            @if ($validation !== null && $validation->statut === 'confirme')
                @if ($validation->en_retard)
                    ({{ __('planning_check.late') }})
                @endif
                · <a href="{{ route('bundle.planning-check.print', $validation->id) }}">{{ __('planning_check.print') }}</a>
            @endif
        </p>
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

    @if ($peut_confirmer)
        <form method="post" action="{{ route('bundle.planning-check.confirm', $magasin['id']) }}">
            @csrf
            @if ($shifts === [])
                <p>
                    <input id="pc-vide" type="checkbox" name="vide" value="1">
                    <label for="pc-vide">{{ __('planning_check.confirm_empty') }}</label>
                </p>
            @endif
            <button class="button" type="submit">{{ __('planning_check.confirm') }}</button>
        </form>
    @endif

    <h2>{{ __('planning_check.history') }}</h2>
    @forelse ($historique as $ligne)
        @if ($loop->first)
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ __('planning_check.col_date') }}</th>
                        <th scope="col">{{ __('planning_check.col_status') }}</th>
                        <th scope="col"></th>
                    </tr>
                </thead>
                <tbody>
        @endif
                    <tr>
                        <td>{{ $ligne->date_cible }}</td>
                        <td>{{ __('planning_check.status_'.$ligne->statut) }}@if ($ligne->en_retard) ({{ __('planning_check.late') }})@endif</td>
                        <td>
                            @if ($ligne->statut === 'confirme')
                                <a href="{{ route('bundle.planning-check.print', $ligne->id) }}">{{ __('planning_check.print') }}</a>
                            @endif
                        </td>
                    </tr>
        @if ($loop->last)
                </tbody>
            </table>
        @endif
    @empty
        <p>{{ __('planning_check.no_history') }}</p>
    @endforelse
@endcomponent
