@extends('layouts.admin')

@section('title', 'Log Email')

@section('content')
    <div class="page-head">
        <h1 class="page-title">Log Pengiriman Email</h1>
        <p class="page-sub">Catatan seluruh pengiriman email sistem. Email yang gagal dapat dikirim ulang dari halaman ini.</p>
    </div>

    <div class="menu-grid" style="margin-bottom: 24px;">
        <div class="menu-card">
            <h2>Total Log</h2>
            <p>Semua percobaan pengiriman</p>
            <span class="stat">{{ $summary['total'] }} email</span>
        </div>
        <div class="menu-card">
            <h2>Terkirim</h2>
            <p>Berhasil diserahkan ke mailer</p>
            <span class="stat">{{ $summary['sent'] }} email</span>
        </div>
        <div class="menu-card">
            <h2>Gagal</h2>
            <p>Perlu percobaan kirim ulang</p>
            <span class="stat {{ $summary['failed'] > 0 ? 'stat--alert' : '' }}">{{ $summary['failed'] }} email</span>
        </div>
        <div class="menu-card">
            <h2>Dilewati</h2>
            <p>Email belum terverifikasi</p>
            <span class="stat">{{ $summary['skipped'] }} email</span>
        </div>
    </div>

    <div class="toolbar">
        <form action="{{ route('admin.email-logs.index') }}" method="GET" class="search" role="search">
            <label for="q" class="sr-only">Cari email</label>
            <input id="q" type="search" name="q" value="{{ $q }}" placeholder="Cari penerima atau subjek...">

            <label for="status" class="sr-only">Status</label>
            <select id="status" name="status" onchange="this.form.submit()" style="width: auto;">
                <option value="">Semua status</option>
                <option value="failed" @selected($status === 'failed')>Gagal</option>
                <option value="sent" @selected($status === 'sent')>Terkirim</option>
                <option value="skipped" @selected($status === 'skipped')>Dilewati</option>
            </select>

            <label for="type" class="sr-only">Jenis</label>
            <select id="type" name="type" onchange="this.form.submit()" style="width: auto;">
                <option value="">Semua jenis</option>
                <option value="account_deleted" @selected($type === 'account_deleted')>Penghapusan Akun</option>
                <option value="verify_email" @selected($type === 'verify_email')>Verifikasi Email</option>
                <option value="password_reset" @selected($type === 'password_reset')>Reset Password</option>
                <option value="premium_expiry_reminder" @selected($type === 'premium_expiry_reminder')>Pengingat Premium</option>
                <option value="chat_reply_notification" @selected($type === 'chat_reply_notification')>Notifikasi Balasan Chat</option>
            </select>

            <button type="submit" class="btn btn-ghost">Cari</button>
            @if ($q !== '' || $status !== '' || $type !== '')
                <a href="{{ route('admin.email-logs.index') }}" class="btn btn-ghost">Reset</a>
            @endif
        </form>
    </div>

    <section class="panel">
        @if ($logs->isEmpty())
            <div class="empty">
                <strong>Belum ada catatan email</strong>
                Catatan akan muncul otomatis saat sistem mengirim email verifikasi, reset password, atau pemberitahuan.
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="col-no">No</th>
                            <th>Penerima</th>
                            <th>Jenis & Subjek</th>
                            <th>Status</th>
                            <th>Percobaan</th>
                            <th>Waktu</th>
                            <th class="col-act">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td class="col-no">{{ $logs->firstItem() + $loop->index }}</td>
                                <td data-label="Penerima" style="overflow-wrap: anywhere;">
                                    <span class="strong">{{ $log->recipient_name ?: '-' }}</span><br>
                                    <small class="muted">{{ $log->recipient_email }}</small>
                                </td>
                                <td data-label="Jenis & Subjek">
                                    <span class="strong">{{ $log->typeLabel() }}</span><br>
                                    <small class="muted">{{ $log->subject }}</small>
                                    @if ($log->error_message)
                                        <div style="margin-top: 4px; font-size: 12px; color: var(--danger); overflow-wrap: anywhere;">
                                            {{ $log->error_message }}
                                        </div>
                                    @endif
                                </td>
                                <td data-label="Status">
                                    @if ($log->status === 'sent')
                                        <span class="badge badge--ok">Terkirim</span>
                                    @elseif ($log->status === 'failed')
                                        <span class="badge badge--warn">Gagal</span>
                                    @else
                                        <span class="badge badge--free">Dilewati</span>
                                    @endif
                                </td>
                                <td data-label="Percobaan">{{ $log->attempts }}x</td>
                                <td data-label="Waktu" style="white-space: nowrap;">
                                    {{ ($log->last_attempt_at ?? $log->created_at)?->locale('id')->translatedFormat('j M Y, H:i') }}
                                </td>
                                <td class="col-act">
                                    @if ($log->status === 'failed')
                                        <form action="{{ route('admin.email-logs.retry', $log) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-edit">Kirim Ulang</button>
                                        </form>
                                    @else
                                        <span class="muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $logs->links('admin.partials.pagination') }}
        @endif
    </section>
@endsection
