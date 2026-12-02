<?php

namespace App\Http\Controllers\Staff;

use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response;

class CustomerController extends StaffController
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'pelanggan')) {
            return $redirect;
        }

        $data = $request->validate([
            'id' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! isset($data['id'])) {
            $rows = Customer::with('user:id,alamat')->withCount('orders')->orderBy('nama')->orderBy('id')->paginate(15);

            return $this->renderStaff($request, 'pelanggan', $this->tabel(
                ['Nama', 'Nomor HP', 'Alamat', 'Jumlah pesanan'],
                $rows,
                fn ($c) => $this->row([
                    $c->nama,
                    $c->no_telepon,
                    $c->alamat ?: $c->user?->alamat,
                    $c->orders_count,
                ], 'pelanggan', $c->id),
            ));
        }

        $c = Customer::with('user:id,email,alamat')->findOrFail($data['id']);

        $orders = $this->orders()->where('o.customer_id', $c->id)->orderByDesc('o.id')->paginate(15);

        $vouchers = DB::table('vouchers as v')
            ->join('orders as o', 'o.id', '=', 'v.order_id')
            ->where('o.customer_id', $c->id)
            ->orderByDesc('v.id')
            ->paginate(10, ['v.*', 'o.nomor_pesanan'], 'voucher_page');

        return $this->renderStaff($request, 'pelanggan', [
            'detail' => [
                'Nama' => $c->nama,
                'Email' => $c->user?->email,
                'Nomor HP' => $c->no_telepon,
                'Alamat' => $c->alamat ?: $c->user?->alamat,
            ],
            ...$this->daftarPesanan($orders),
            'tambahan' => $this->tabel(
                ['Voucher pesanan', 'Nilai', 'Status'],
                $vouchers,
                fn ($v) => $this->row([
                    $v->nomor_pesanan,
                    $this->rupiah($v->nilai),
                    $this->statusVoucher($v->dipakai_pada, $v->berlaku_sampai),
                ]),
            ),
        ]);
    }
}
