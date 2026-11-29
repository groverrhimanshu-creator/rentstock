@extends('layouts.app')
@section('title', 'Replacement')
@section('content')
@php($admin = \App\Support\Perm::has('replacement.edit|replacement.delete'))
<div class="pg"><h2>Replacement<small>Swap a faulty item for a working one</small></h2>@if (\App\Support\Perm::has('replacement.create'))<a class="ab" href="{{ route('replacement.create') }}">+ New Replacement</a>@endif</div>
<div class="cd">
    @include('partials.list-controls')
    <div class="tw"><table class="t">
        <thead><tr><th>Date</th><th>Type</th><th>Customer</th><th>Faulty</th><th>Replaced with</th><th>Condition</th><th>Reason</th><th>Credit note</th><th>DC copy</th>@if ($admin)<th></th>@endif</tr></thead>
        <tbody>
            @forelse ($rows as $r)
                <tr class="clk" data-href="{{ route('replacement.show', $r->id) }}"><td>{{ \Carbon\Carbon::parse($r->created_at)->format('d/m/Y') }}</td><td>{{ $r->kind }}</td><td>{{ $r->customer }}</td><td><span class="bc">{{ $prefix . $r->old_code }}</span></td><td><span class="bc">{{ $prefix . $r->new_code }}</span></td><td>{{ $r->fault ?: '-' }}</td><td>{{ $r->reason ?: '-' }}</td><td>{{ $r->cn ?: '-' }}</td><td>@include('partials.dc-cell', ['kind' => 'replacement', 'id' => $r->id, 'file' => $r->dc_file])</td>
                    @if ($admin)<td><div class="rowx" style="flex-wrap:nowrap">@if (\App\Support\Perm::has('replacement.edit'))<a class="ab sm" href="{{ route('replacement.edit', $r->id) }}">Edit</a>@endif @if (\App\Support\Perm::has('replacement.delete'))@include('partials.delete-btn', ['action' => route('replacement.destroy', $r->id), 'what' => 'replacement', 'cls' => 'sm', 'confirm' => 'Delete this replacement? Both items go back where they were. This cannot be undone.'])@endif</div></td>@endif</tr>
            @empty
                <tr><td class="empty" colspan="{{ $admin ? 10 : 9 }}">Nothing to show</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @include('partials.pager')
</div>
@endsection
