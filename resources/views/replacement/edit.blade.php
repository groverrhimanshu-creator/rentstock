@extends('layouts.app')
@section('title', 'Edit replacement')
@section('content')
<div class="pg"><h2>Edit replacement<small>{{ $r->cname }} · {{ $r->kind }}</small></h2><a class="ab" href="{{ route('replacement.show', $r->id) }}">Back</a></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('replacement.update', $r->id) }}" autocomplete="off">
    @csrf
    @method('PUT')
    <div class="cd"><h3>Items</h3>
        <div class="fg">
            <label class="f"><span>Faulty item (came back)</span><input value="{{ $prefix . $r->old_code }}" disabled></label>
            <label class="f"><span>Replaced with</span><input value="{{ $prefix . $r->new_code }}" disabled></label>
        </div>
        <p class="hint">The items cannot be changed here. To change them, delete this replacement and make a new one.</p>
    </div>
    <div class="cd"><h3>Details</h3>
        <div class="fg">
            @if ($r->kind !== \App\Support\Moves::KIND_UPGRADE)
                <label class="f"><span>Condition of the item that came back</span><select name="fault">@foreach ($faults as $f)<option @selected(old('fault', $r->fault) === $f)>{{ $f }}</option>@endforeach</select></label>
            @endif
            <label class="f"><span>Reason</span><input name="reason" maxlength="255" value="{{ old('reason', $r->reason) }}"></label>
        </div>
    </div>
    <div class="rowx"><button class="ab solid">Save changes</button><a class="ab" href="{{ route('replacement.show', $r->id) }}">Cancel</a></div>
</form>
@endsection
