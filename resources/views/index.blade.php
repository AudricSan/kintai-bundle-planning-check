@component('layouts.app', ['titre' => __('planning_check.page_title')])
    <h1>{{ __('planning_check.page_title') }}</h1>
    <p>{{ __('planning_check.page_hint') }}</p>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    @if ($lignes === [])
        <p>{{ __('planning_check.no_store') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">{{ __('planning_check.col_store') }}</th>
                    <th scope="col">{{ __('planning_check.col_date') }}</th>
                    <th scope="col">{{ __('planning_check.col_status') }}</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lignes as $ligne)
                    <tr>
                        <td>{{ $ligne['magasin']['nom'] }}</td>
                        <td>{{ $ligne['date'] }}</td>
                        <td>{{ __('planning_check.status_'.$ligne['statut']) }}</td>
                        <td><a href="{{ route('bundle.planning-check.show', $ligne['magasin']['id']) }}">{{ __('planning_check.open') }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endcomponent
