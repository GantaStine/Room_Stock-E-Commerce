@extends('layouts.app')
@section('title', 'Pelanggan')
@section('content')
<div class="admin-page admin-customers">
<div class="admin-head"><div><span class="eyebrow">ROOMSTOCK · {{ auth()->user()->role === 'owner' ? 'OWNER' : 'ADMIN CABANG' }}</span><h1>Pelanggan</h1><p class="muted">Kelola akses akun pelanggan.</p></div></div>
@include('admin.partials.navigation')
<div class="table-wrap"><table><thead><tr><th>Nama</th><th>Email</th><th>Telepon</th><th>Bergabung</th><th>Status akun</th><th>Tindakan</th></tr></thead><tbody>
@forelse($customers as $customer)<tr><td>{{ $customer->name }}</td><td>{{ $customer->email }}</td><td>{{ $customer->phone ?: '—' }}</td><td>{{ $customer->created_at->format('d M Y') }}</td><td><span class="badge">{{ $customer->is_active ? 'aktif' : 'nonaktif' }}</span></td><td><form method="post" action="{{ route('admin.customers.toggle',$customer) }}">@csrf @method('PATCH')<button class="button button-small {{ $customer->is_active ? 'button-danger' : '' }}">{{ $customer->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form></td></tr>@empty<tr><td colspan="6">Belum ada pelanggan.</td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $customers->links() }}</div>
</div>
@endsection
