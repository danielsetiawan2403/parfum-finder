@extends('layouts.admin')

@section('title', 'Data User')

@section('content')
    <div class="page-head">
        <h1 class="page-title">Kelola Data User (Customer)</h1>
        <p class="page-sub">Kelola akun customer, status verifikasi email, penonaktifan sementara, dan pemulihan akun terhapus.</p>
    </div>

    <div class="menu-grid" style="margin-bottom: 24px;">
        <a href="{{ route('admin.users.index', ['status' => 'aktif']) }}" class="menu-card">
            <h2>Akun Aktif</h2>
            <p>Customer yang dapat login</p>
            <span class="stat">{{ $counts['aktif'] }} user</span>
        </a>
        <a href="{{ route('admin.users.index', ['status' => 'nonaktif']) }}" class="menu-card">
            <h2>Dinonaktifkan</h2>
            <p>Akun dinonaktifkan sementara</p>
            <span class="stat {{ $counts['nonaktif'] > 0 ? 'stat--alert' : '' }}">{{ $counts['nonaktif'] }} user</span>
        </a>
        <a href="{{ route('admin.users.index', ['status' => 'terhapus']) }}" class="menu-card">
            <h2>Akun Terhapus</h2>
            <p>Soft delete — dapat dipulihkan</p>
            <span class="stat">{{ $counts['terhapus'] }} user</span>
        </a>
    </div>

    <div class="toolbar">
        <form action="{{ route('admin.users.index') }}" method="GET" class="search" role="search">
            <label for="q" class="sr-only">Cari user</label>
            <input id="q" type="search" name="q" value="{{ $q }}" placeholder="Cari nama, email, atau username...">

            <label for="status" class="sr-only">Status akun</label>
            <select id="status" name="status" onchange="this.form.submit()" style="width: auto;">
                <option value="aktif" @selected($status === 'aktif')>Aktif</option>
                <option value="nonaktif" @selected($status === 'nonaktif')>Dinonaktifkan</option>
                <option value="terhapus" @selected($status === 'terhapus')>Terhapus (Soft Delete)</option>
                <option value="semua" @selected($status === 'semua')>Semua status</option>
            </select>

            <button type="submit" class="btn btn-ghost">Cari</button>
            @if ($q !== '' || $status !== 'aktif')
                <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">Reset</a>
            @endif
        </form>
    </div>

    <section class="panel">
        @if ($users->isEmpty())
            <div class="empty">
                @if ($q !== '')
                    <strong>Tidak ada user yang cocok</strong>
                    Coba kata kunci atau filter status lain.
                @else
                    <strong>Tidak ada user pada kategori ini</strong>
                    Data akun customer akan tampil di sini sesuai statusnya.
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="col-no">No</th>
                            <th>Nama Lengkap</th>
                            <th>Email</th>
                            <th>Username</th>
                            <th>Status</th>
                            <th class="col-act">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            @php $active = $user->subscriptions->first(); @endphp
                            <tr>
                                <td class="col-no">{{ $users->firstItem() + $loop->index }}</td>
                                <td data-label="Nama Lengkap">
                                    <span class="strong">{{ $user->name }}</span>
                                    @if ($user->trashed() && $user->deletion_reason)
                                        <div class="muted" style="font-size: 12px; margin-top: 4px;">
                                            Alasan hapus: {{ $user->deletion_reason }}
                                        </div>
                                    @elseif (! $user->isActive() && $user->deactivation_reason)
                                        <div class="muted" style="font-size: 12px; margin-top: 4px;">
                                            Alasan nonaktif: {{ $user->deactivation_reason }}
                                        </div>
                                    @endif
                                </td>
                                <td data-label="Email" style="overflow-wrap: anywhere;">
                                    {{ $user->email }}
                                    <div style="margin-top: 4px;">
                                        @if ($user->hasVerifiedEmail())
                                            <span class="badge badge--ok">Email terverifikasi</span>
                                        @else
                                            <span class="badge badge--free">Belum verifikasi</span>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="Username">{{ $user->username }}</td>
                                <td data-label="Status">
                                    <div style="display: flex; flex-direction: column; gap: 4px; align-items: flex-start;">
                                        @if ($user->trashed())
                                            <span class="badge badge--warn">Terhapus</span>
                                        @elseif (! $user->isActive())
                                            <span class="badge badge--warn">Dinonaktifkan</span>
                                        @elseif ($active)
                                            <span class="badge badge--pro">Premium s/d {{ $active->ends_at->locale('id')->translatedFormat('j M Y') }}</span>
                                        @else
                                            <span class="badge badge--free">Gratis</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="col-act">
                                    <div class="cell-actions">
                                        @if ($user->trashed())
                                            {{-- MR-12: Pulihkan akun terhapus --}}
                                            <form action="{{ route('admin.users.restore', $user->id) }}" method="POST"
                                                  data-confirm="Akun &quot;{{ $user->name }}&quot; akan dipulihkan dan dapat login kembali."
                                                  data-confirm-title="Pulihkan akun?"
                                                  data-confirm-ok="Pulihkan">
                                                @csrf
                                                <button type="submit" class="btn btn-edit">Pulihkan</button>
                                            </form>
                                        @else
                                            @if ($user->isActive())
                                                {{-- MR-12: Nonaktifkan sementara --}}
                                                <form action="{{ route('admin.users.deactivate', $user) }}" method="POST"
                                                      data-confirm="Akun &quot;{{ $user->name }}&quot; akan dinonaktifkan sementara sehingga tidak bisa login sampai diaktifkan kembali."
                                                      data-confirm-title="Nonaktifkan akun?"
                                                      data-confirm-ok="Nonaktifkan"
                                                      data-reason>
                                                    @csrf
                                                    <input type="hidden" name="reason" value="">
                                                    <button type="submit" class="btn btn-edit">Nonaktifkan</button>
                                                </form>
                                            @else
                                                {{-- MR-12: Aktifkan kembali --}}
                                                <form action="{{ route('admin.users.activate', $user) }}" method="POST"
                                                      data-confirm="Aktifkan kembali akun &quot;{{ $user->name }}&quot;?"
                                                      data-confirm-title="Aktifkan akun?"
                                                      data-confirm-ok="Aktifkan">
                                                    @csrf
                                                    <button type="submit" class="btn btn-edit">Aktifkan</button>
                                                </form>
                                            @endif

                                            {{-- Soft delete dengan alasan --}}
                                            <form action="{{ route('admin.users.destroy', $user) }}" method="POST"
                                                  data-confirm="Akun &quot;{{ $user->name }}&quot; akan dihapus dan tidak bisa login lagi. Ulasan dan riwayat chat-nya ikut dihapus, sedangkan riwayat pembayaran dan pesanannya tetap disimpan untuk laporan."
                                                  data-confirm-title="Hapus user?"
                                                  data-reason>
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="reason" value="">
                                                <button type="submit" class="btn btn-danger">Hapus</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $users->links('admin.partials.pagination') }}
        @endif
    </section>
@endsection
