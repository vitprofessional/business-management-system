{{-- Name, phone, yearly %, start date, note (and Active when editing) --}}
<div>
    <label class="bm-label" for="name">Name</label>
    <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $inv->name ?? '') }}" maxlength="255" required>
</div>
<div>
    <label class="bm-label" for="phone">Phone <small>optional</small></label>
    <input type="text" class="form-control" id="phone" name="phone" value="{{ old('phone', $inv->phone ?? '') }}" maxlength="50">
</div>
<div>
    <label class="bm-label" for="profit_percent">{{ isset($inv) ? 'Default yearly % for new investments' : 'Yearly profit (%)' }}</label>
    <input type="number" step="0.001" min="0" max="100" class="form-control" id="profit_percent" name="profit_percent" value="{{ old('profit_percent', isset($inv) ? rtrim(rtrim(number_format($inv->profit_percent, 3, '.', ''), '0'), '.') : '') }}" required>
    <small class="bm-help">{{ isset($inv) ? 'Only fills in the % for the next investment. Each investment keeps its own %.' : 'For the first investment. Monthly profit = amount × % ÷ 100 ÷ 12 (12% a year on ৳ 100,000 = ৳ 1,000 a month). Later investments can each have their own %.' }}</small>
</div>
<div>
    <label class="bm-label" for="start_date">{{ isset($inv) ? 'Joined on' : 'Start date' }}</label>
    <input type="date" class="form-control" id="start_date" name="start_date" value="{{ old('start_date', isset($inv) ? $inv->start_date->toDateString() : now()->toDateString()) }}" required>
</div>
<div>
    <label class="bm-label" for="note">Note <small>optional</small></label>
    <input type="text" class="form-control" id="note" name="note" value="{{ old('note', $inv->note ?? '') }}" maxlength="255">
</div>
@isset($inv)
<div class="form-check">
    <input type="hidden" name="is_active" value="0">
    <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $inv->is_active))>
    <label class="form-check-label" for="is_active">Active (earns monthly profit)</label>
</div>
@endisset
