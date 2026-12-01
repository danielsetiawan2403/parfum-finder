@extends('layouts.admin')

@section('title', 'Edit Parfum')
@section('page-class', 'page--narrow')

@section('content')
    <div class="form-head">
        <a href="{{ route('admin.perfumes.index') }}" class="btn btn-ghost">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
            Kembali
        </a>
        <h1 class="page-title">Edit Parfum</h1>
    </div>

    <section class="panel" style="margin-bottom: 24px;">
        <div class="panel-body">
            @include('admin.perfumes._form', [
                'action'      => route('admin.perfumes.update', $perfume),
                'method'      => 'PUT',
                'submitLabel' => 'Simpan perubahan',
            ])
        </div>
    </section>

    {{-- MR-09: Riwayat perubahan stok parfum --}}
    @if (isset($stockLogs) && $stockLogs->isNotEmpty())
        <section class="panel">
            <div class="panel-body">
                <h2 style="margin: 0 0 12px; font-size: 18px;">Riwayat Perubahan Stok</h2>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Aktor</th>
                                <th>Perubahan</th>
                                <th>Stok</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($stockLogs as $log)
                                <tr>
                                    <td style="white-space: nowrap;">{{ $log->created_at?->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                                    <td>{{ $log->user?->name ?? 'Sistem' }}</td>
                                    <td>
                                        <span class="badge {{ $log->change >= 0 ? 'badge--ok' : 'badge--warn' }}">
                                            {{ $log->change >= 0 ? '+' . $log->change : $log->change }}
                                        </span>
                                    </td>
                                    <td style="white-space: nowrap;">{{ $log->stock_before }} &rarr; <strong>{{ $log->stock_after }}</strong></td>
                                    <td>{{ $log->reason }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif
@endsection
