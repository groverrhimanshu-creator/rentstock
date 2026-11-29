@extends('layouts.app')
@section('title', 'Sale return')
@section('content')
@php($admin = \App\Support\Perm::has('salereturn.delete'))
<div class="pg"><h2>Sale return<small>Items sold to a customer that come back. A credit note is made.</small></h2>@if (\App\Support\Perm::has('salereturn.create'))<a class="ab" href="{{ route('salereturn.create') }}">+ New Sale Return</a>@endif</div>
<div class="cd">
    @include('partials.list-controls')
    <div class="tw"><table class="t">
        <thead><tr><th>Credit note</th><th>Date</th><th>Customer</th><th class="num">Items</th><th>Reason</th><th class="num">Amount</th>@if ($admin)<th></th>@endif</tr></thead>
        <tbody>
            @forelse ($rows as $r)
                <tr class="clk" data-href="{{ route('salereturn.show', $r->id) }}"><td>{{ $r->no }}</td><td>{{ \Carbon\Carbon::parse($r->created_at)->format('d/m/Y') }}</td><td>{{ $r->customer }}</td><td class="num">{{ $r->items }}</td><td>{{ $r->reason ?: '-' }}</td><td class="num">{{ \App\Support\Tax::money($r->total) }}</td>
                    @if ($admin)<td>@include('partials.delete-btn', ['action' => route('salereturn.destroy', $r->id), 'what' => 'credit note', 'cls' => 'sm', 'confirm' => 'Delete credit note ' . $r->no . '? The items are marked as sold to the customer again.'])</td>@endif</tr>
            @empty
                <tr><td class="empty" colspan="{{ $admin ? 7 : 6 }}">Nothing to show</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @include('partials.pager')
</div>
@endsection
