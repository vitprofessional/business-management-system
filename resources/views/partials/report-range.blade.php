{{-- Range filter for statements. Needs: $route, $range, $pickName, $pickLabel, $pickAll, $pickOptions (id => label), $pickValue --}}
<form method="GET" action="{{ route($route) }}" class="bm-panel no-print">
    <div class="bm-panel-body">
        <div class="bm-audit-filter">
            <div style="min-width:240px"><label class="bm-label" for="f-pick">{{ $pickLabel }}</label>
                <select class="form-select" id="f-pick" name="{{ $pickName }}" onchange="this.form.submit()">
                    <option value="">{{ $pickAll }}</option>
                    @foreach($pickOptions as $id => $label)<option value="{{ $id }}" @selected((string) $pickValue === (string) $id)>{{ $label }}</option>@endforeach
                </select></div>
            <div><label class="bm-label" for="f-from">From</label><input type="date" id="f-from" name="from" value="{{ $range['from'] }}" class="form-control"></div>
            <div><label class="bm-label" for="f-to">To</label><input type="date" id="f-to" name="to" value="{{ $range['to'] }}" class="form-control"></div>
            <input type="hidden" name="range" value="custom">
            <div class="align-self-end"><button type="submit" class="bm-btn bm-btn-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> Show</button></div>
        </div>
        <div class="bm-chip-row"><span>Quick:</span>
            @foreach(['today' => 'Today', 'week' => 'Last 7 days', 'month' => 'This month', 'year' => 'This year', 'all' => 'All time'] as $k => $l)
                <a class="bm-pill-link {{ $range['key'] === $k ? 'is-on' : '' }}" href="{{ route($route, array_filter([$pickName => $pickValue, 'range' => $k])) }}">{{ $l }}</a>
            @endforeach
        </div>
    </div>
</form>
