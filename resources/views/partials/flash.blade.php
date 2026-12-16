{{-- Success / error / validation messages in the Bank Manager style --}}
@if(session()->has('success'))
    <div class="alert alert-success mb-0"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <span>{{ session('success') }}</span></div>
@endif
@if(session()->has('error'))
    <div class="alert alert-danger mb-0"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> <span>{{ session('error') }}</span></div>
@endif
@if($errors->any())
    <div class="alert alert-danger mb-0"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
        <span>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</span>
    </div>
@endif
