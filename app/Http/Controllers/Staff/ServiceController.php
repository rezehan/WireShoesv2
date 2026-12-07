<?php

namespace App\Http\Controllers\Staff;

use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;

class ServiceController extends StaffController
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'layanan')) {
            return $redirect;
        }

        $data = $request->validate([
            'id' => ['nullable', 'integer', 'min:1'],
        ]);

        $s = isset($data['id']) ? Service::findOrFail($data['id']) : null;

        return $this->renderStaff($request, 'layanan', [
            ...$this->tabel(
                ['Layanan', 'Tarif', 'Estimasi', 'Ketersediaan'],
                Service::orderBy('nama')->paginate(15),
                fn ($row) => $this->row([
                    $row->nama,
                    $this->rupiah($row->harga),
                    $row->estimasi_hari.' hari',
                    $row->aktif ? 'Aktif' : 'Nonaktif',
                ], 'layanan', $row->id),
            ),
            'forms' => [
                $this->form($s ? 'Edit layanan' : 'Tambah layanan', route('staff.layanan.store'), [
                    $this->field('id', '', $s?->id, 'hidden'),
                    $this->field('nama', 'Nama layanan', $s?->nama),
                    $this->field('harga', 'Tarif (Rp)', $s ? (float) $s->harga : null, 'number'),
                    $this->field('estimasi_hari', 'Estimasi (hari)', $s?->estimasi_hari, 'number'),
                    $this->field('aktif', 'Ketersediaan', $s && ! $s->aktif ? '0' : '1', 'select', [
                        '1' => 'Aktif',
                        '0' => 'Nonaktif',
                    ]),
                ]),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request);

        $id = $request->validate(['id' => 'nullable|integer'])['id'] ?? null;
        $s = $id ? Service::findOrFail($id) : new Service;

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', Rule::unique('services')->ignore($s->id)],
            'harga' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2',
            'estimasi_hari' => 'required|integer|min:1|max:255',
            'aktif' => 'required|boolean',
        ]);

        $layananBawaan = array_column(Service::LAYANAN_BAWAAN, 'nama');

        $this->pastikan(
            ! in_array($s->nama, $layananBawaan, true) || $data['nama'] === $s->nama,
            'nama',
            'Nama layanan ini digunakan di pilihan layanan pelanggan.',
        );

        $minimum = Service::tarifDasar($data['nama']);

        $this->pastikan(
            (float) $data['harga'] >= $minimum,
            'harga',
            'Tarif awal minimal '.$this->rupiah($minimum).'.',
        );

        $s->fill($data)->save();

        return $this->redirectSaved('layanan', ['id' => $s->id]);
    }
}
