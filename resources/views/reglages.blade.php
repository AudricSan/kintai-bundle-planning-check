@component('layouts.app', ['titre' => __('planning_check.settings_title', ['magasin' => $magasin['nom']])])
    <h1>{{ __('planning_check.settings_title', ['magasin' => $magasin['nom']]) }}</h1>

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    @endif

    <form method="post" action="{{ route('bundle.planning-check.settings.save', $magasin['id']) }}">
        @csrf
        <p>
            <input id="pc-actif" type="checkbox" name="actif" value="1" @checked(old('actif', $reglages['actif']))>
            <label for="pc-actif">{{ __('planning_check.field_enabled') }}</label>
        </p>

        <label for="pc-rappel">{{ __('planning_check.field_reminder_time') }}</label>
        <input id="pc-rappel" type="time" name="heure_rappel" value="{{ old('heure_rappel', $reglages['heure_rappel']) }}" required>

        <label for="pc-limite">{{ __('planning_check.field_deadline_time') }}</label>
        <input id="pc-limite" type="time" name="heure_limite" value="{{ old('heure_limite', $reglages['heure_limite']) }}" required>

        <fieldset>
            <legend>{{ __('planning_check.field_days') }}</legend>
            @foreach (range(1, 7) as $jour)
                <input id="pc-jour-{{ $jour }}" type="checkbox" name="jours[]" value="{{ $jour }}" @checked(in_array($jour, (array) old('jours', $reglages['jours']), false))>
                <label for="pc-jour-{{ $jour }}">{{ __('planning_check.day_'.$jour) }}</label>
            @endforeach
        </fieldset>

        <p>{{ __('planning_check.timezone_hint', ['fuseau' => $magasin['fuseau']]) }}</p>

        <button class="button" type="submit">{{ __('planning_check.save') }}</button>
        <a href="{{ route('bundle.planning-check.show', $magasin['id']) }}">{{ __('planning_check.back_store') }}</a>
    </form>
@endcomponent
