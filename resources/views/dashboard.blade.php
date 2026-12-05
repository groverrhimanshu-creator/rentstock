@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="pg"><h2>Dashboard<small>Welcome, {{ auth()->user()->name }}</small></h2></div>
@php
    $cards = [
        ['box', 'In stock', $c['in_stock'], 'inv:in_stock', ''],
        ['rent', 'On rent', $c['rented'], 'inv:rented', ''],
        ['warn', 'Overdue returns', $c['overdue'], 'reports', 'alert'],
        ['wrench', 'In repair', $c['repair'], 'inv:repair', ''],
        ['bars', 'Non-barcode in stock', $c['qty'], 'inv:@qty', ''],
        ['rent', 'Non-barcode on rent', $c['qty_rent'] ?? 0, 'inv:@qtyrent', ''],
        ['warn', 'Payments overdue', $c['pay_overdue'], 'payments', 'alert'],
        ['warn', 'Tasks overdue', $c['tasks_overdue'], 'tasks', $c['tasks_overdue'] > 0 ? 'alert' : ''],
    ];
@endphp
<div class="kp">
    @foreach ($cards as [$icon, $label, $value, $screen, $cls])
        @php($need = str_starts_with($screen, 'inv:') ? 'stock.view' : ($screen === 'reports' ? 'reports.view' : $screen . '.view'))
        @if (\App\Support\Perm::has($need))
        <a class="kc {{ $cls }}" href="{{ str_starts_with($screen, 'inv:@') ? route('stock.inventory', ['view' => substr($screen, 5)]) : (str_starts_with($screen, 'inv:') ? route('stock.inventory', array_filter(['status' => substr($screen, 4)])) : ($screen === 'reports' ? route('reports.index', ['tab' => 2]) : route($screen . '.index', in_array($screen, ['payments', 'tasks'], true) ? ($screen === 'tasks' ? ['f' => 'overdue', 'scope' => 'mine'] : ['f' => 'overdue']) : []))) }}">{!! \App\Support\Icons::get($icon) !!}<span>{{ $label }}</span><b class="plain">{{ $value }}</b></a>
        @else
        <span class="kc {{ $cls }}">{!! \App\Support\Icons::get($icon) !!}<span>{{ $label }}</span><b class="plain">{{ $value }}</b></span>
        @endif
    @endforeach
</div>
@if (\App\Support\Perm::has('tasks.view'))
<div class="cd" @if ($c['tasks_overdue'] > 0) style="border-color:#B3261E" @endif><h3>Tasks due<small style="margin-left:8px"><a href="{{ route('tasks.index') }}">All tasks</a></small></h3>
    @if (($c['team_overdue'] ?? 0) > 0)<p class="hint" style="color:#B3261E;font-weight:700">{{ $c['team_overdue'] }} task{{ $c['team_overdue'] === 1 ? '' : 's' }} of your team {{ $c['team_overdue'] === 1 ? 'is' : 'are' }} overdue. <a href="{{ route('tasks.index', ['scope' => 'all', 'f' => 'overdue']) }}">See who</a></p>@endif
    <div class="tkl">
    @foreach ($tasks as $tk)
        @php($late = $tk->due_date < now()->toDateString())
        <div class="tkr {{ $late ? 'late' : '' }}">
            <div class="tkt"><b>{{ \App\Support\TaskMeta::no($tk->id) }} · {{ $tk->title }}</b><small>{{ $late ? 'Overdue, was due ' : 'Due today ' }}{{ \Carbon\Carbon::parse($tk->due_date)->format('d/m/Y') }}</small></div>
            <span class="pill {{ $late ? 'bad' : 'warn' }}">{{ $late ? 'Overdue' : 'Due today' }}</span>
            @if (\App\Support\Perm::has('tasks.edit'))@include('tasks._actions', ['tk' => $tk, 'today' => now()->toDateString(), 'canEditTask' => true])@endif
        </div>
    @endforeach
    </div>
    @if (!count($tasks))<p class="hint">No task is due or overdue.</p>@endif
</div>
@endif
<div class="cols">
    <div class="cd"><h3>Returns due soon</h3>
        @forelse ($due as $d)
            <p class="hint">@if (\App\Support\Perm::has('stock.view'))<a class="bc" href="{{ route('stock.device', $d->code) }}">{{ $d->bc }}</a>@else<span class="bc">{{ $d->bc }}</span>@endif · {{ $d->model }} · {{ $d->customer }} · due {{ \Carbon\Carbon::parse($d->return_by)->format('d/m/Y') }}</p>
        @empty
            <p class="hint">Nothing due</p>
        @endforelse
    </div>
    <div class="cd"><h3>Latest rentals</h3>
        @forelse ($latest as $r)
            <{{ \App\Support\Perm::has('rental.view|sale.view') ? 'a' : 'div' }} class="lrow" @if (\App\Support\Perm::has('rental.view|sale.view')) href="{{ route('rental.show', $r->id) }}" @endif><span class="l"><b>{{ $r->no }}</b> · {{ $r->customer }}<br><small>{{ \Carbon\Carbon::parse($r->created_at)->format('d/m/Y') }}</small></span><span class="pill info">{{ $r->items }} items</span></{{ \App\Support\Perm::has('rental.view|sale.view') ? 'a' : 'div' }}>
        @empty
            <p class="hint">Nothing yet</p>
        @endforelse
    </div>
</div>
@endsection
