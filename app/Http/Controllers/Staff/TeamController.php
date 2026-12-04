<?php

namespace App\Http\Controllers\Staff;

use App\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Response;

class TeamController extends StaffController
{
    private const ABSENSI = ['hadir', 'izin', 'sakit', 'alpa'];

    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'tim')) {
            return $redirect;
        }

        $data = $request->validate([
            'tab' => ['sometimes', 'string', 'max:30'],
            'id' => ['nullable', 'integer', 'min:1'],
        ]);

        $tabs = ['akun' => 'Akun Staf', 'absensi' => 'Absensi'];
        $tab = ($data['tab'] ?? '') === 'absensi' ? 'absensi' : 'akun';
        $team = DB::table('staff_members');

        if ($tab === 'absensi') {
            $a = isset($data['id']) ? DB::table('staff_attendances')->find($data['id']) : null;

            $rows = DB::table('staff_attendances as a')
                ->join('staff_members as s', 's.id', '=', 'a.staff_member_id')
                ->orderByDesc('a.tanggal')
                ->orderBy('s.nama')
                ->orderByDesc('a.id')
                ->paginate(15, ['a.*', 's.nama']);

            return $this->renderStaff($request, 'tim', [
                'tabs' => $tabs,
                'tab' => $tab,
                ...$this->tabel(
                    ['Tanggal', 'Pekerja', 'Status', 'Masuk', 'Pulang', 'Catatan'],
                    $rows,
                    fn ($r) => $this->row([
                        $r->tanggal,
                        $r->nama,
                        ucfirst($r->status),
                        $r->jam_masuk,
                        $r->jam_pulang,
                        $r->catatan,
                    ], 'tim', $r->id, 'absensi'),
                ),
                'forms' => [
                    $this->form($a ? 'Koreksi absensi' : 'Catat absensi', route('staff.tim.absensi'), [
                        $this->field('id', '', $a?->id, 'hidden'),
                        [
                            ...$this->field(
                                'staff_member_id',
                                'Pekerja',
                                $a?->staff_member_id,
                                'select',
                                ['' => 'Pilih pekerja'] + $team->orderBy('nama')->pluck('nama', 'id')->all(),
                            ),
                            'locked' => (bool) $a,
                        ],
                        [
                            ...$this->field(
                                'tanggal',
                                'Tanggal (WITA)',
                                $a?->tanggal ?? CarbonImmutable::today(self::TZ)->toDateString(),
                                'date',
                            ),
                            'locked' => (bool) $a,
                        ],
                        $this->field(
                            'status',
                            'Status',
                            $a?->status ?? 'hadir',
                            'select',
                            array_combine(self::ABSENSI, array_map('ucfirst', self::ABSENSI)),
                        ),
                        $this->field('jam_masuk', 'Jam masuk', substr($a?->jam_masuk ?? '', 0, 5), 'time'),
                        $this->field('jam_pulang', 'Jam pulang', substr($a?->jam_pulang ?? '', 0, 5), 'time'),
                        $this->field('catatan', 'Catatan', $a?->catatan),
                    ]),
                ],
            ]);
        }

        $pekerja = isset($data['id'])
            ? (clone $team)->whereIn('jabatan', ['teknisi', 'kurir'])->find($data['id'])
            : null;

        $akun = User::with('branch:id,nama')
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_KASIR, User::ROLE_TEKNISI, User::ROLE_KURIR])
            ->whereNotNull('firebase_uid')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'branch_id']);

        $branchOptions = ['' => 'Pertahankan cabang saat ini'] + Branch::aktif()
            ->orderByDesc('is_pusat')
            ->orderBy('nama')
            ->pluck('nama', 'id')
            ->all();

        return $this->renderStaff($request, 'tim', [
            'tabs' => $tabs,
            'tab' => $tab,
            ...$this->tabel(
                ['Pekerja', 'Jabatan'],
                $team->orderBy('nama')->orderBy('id')->paginate(15),
                fn ($s) => $this->row([$s->nama, ucfirst($s->jabatan)], $s->user_id ? null : 'tim', $s->id, 'akun'),
            ),
            'tambahan' => [
                'kolom' => ['Akun Firebase', 'Email', 'Hak akses', 'Cabang'],
                'baris' => $akun->map(fn ($u) => $this->row([
                    $u->name,
                    $u->email,
                    ucfirst($u->role),
                    $u->branch?->nama ?? '—',
                ])),
            ],
            'forms' => [
                $this->form($pekerja ? 'Edit nama pekerja' : 'Tambah teknisi atau kurir', route('staff.tim.pekerja'), [
                    $this->field('id', '', $pekerja?->id, 'hidden'),
                    $this->field('nama', 'Nama pekerja', $pekerja?->nama),
                    [
                        ...$this->field('jabatan', 'Jabatan', $pekerja?->jabatan ?? 'teknisi', 'select', [
                            'teknisi' => 'Teknisi',
                            'kurir' => 'Kurir',
                        ]),
                        'locked' => (bool) $pekerja,
                    ],
                ]),
                $this->form('Atur akses akun staf dan daftarkan absensi', route('staff.tim.akun'), [
                    $this->field(
                        'user_id',
                        'Akun staf',
                        '',
                        'select',
                        ['' => 'Pilih akun'] + $akun->pluck('email', 'id')->all(),
                    ),
                    $this->field('role', 'Hak akses', '', 'select', [
                        '' => 'Pilih hak akses',
                        'admin' => 'Admin',
                        'kasir' => 'Kasir',
                        'teknisi' => 'Teknisi',
                        'kurir' => 'Kurir',
                    ]),
                    $this->field('branch_id', 'Cabang tugas', '', 'select', $branchOptions),
                ]),
            ],
        ]);
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request);

        $data = $request->validate([
            'id' => 'nullable|integer',
            'nama' => 'required|string|max:100',
            'jabatan' => 'required|in:teknisi,kurir',
        ]);

        $team = DB::table('staff_members');

        if (isset($data['id'])) {
            $pekerja = $team->whereIn('jabatan', ['teknisi', 'kurir'])->find($data['id']);
            abort_unless($pekerja, 404);

            DB::table('staff_members')->where('id', $pekerja->id)->update(['nama' => $data['nama']]);
        } else {
            $team->insert(['nama' => $data['nama'], 'jabatan' => $data['jabatan']]);
        }

        return $this->redirectSaved('tim', ['tab' => 'akun']);
    }

    public function updateAccount(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request);

        $data = $request->validate([
            'user_id' => 'required|integer',
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_KASIR, User::ROLE_TEKNISI, User::ROLE_KURIR])],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
        ]);

        DB::transaction(function () use ($data, $request): void {
            $akun = User::query()
                ->whereIn('id', [$request->user()->id, $data['user_id']])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            abort_unless($akun->get($request->user()->id)?->isAdmin(), 403);
            $u = $akun->get($data['user_id']);
            abort_unless($u, 404);
            abort_unless($u->isStaf() && $u->firebase_uid, 403);

            $this->pastikan(
                ! $u->is($request->user()) || $data['role'] === $u->role,
                'role',
                'Hak akses akun yang sedang dipakai tidak bisa diubah.',
            );

            $updates = ['role' => $data['role']];

            if (! empty($data['branch_id'])) {
                $updates['branch_id'] = $data['branch_id'];
            }

            $u->update($updates);

            DB::table('staff_members')->updateOrInsert(['user_id' => $u->id], [
                'nama' => Str::limit($u->name, 100, ''),
                'jabatan' => $data['role'],
            ]);
        }, attempts: 3);

        return $this->redirectSaved('tim', ['tab' => 'akun']);
    }

    public function storeAttendance(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request);

        $data = $request->validate([
            'id' => 'nullable|integer',
            'staff_member_id' => 'required|integer|exists:staff_members,id',
            'tanggal' => 'required|date_format:Y-m-d',
            'status' => ['required', Rule::in(self::ABSENSI)],
            'jam_masuk' => ['required_if:status,hadir', 'nullable', 'date_format:H:i'],
            'jam_pulang' => ['nullable', 'date_format:H:i'],
            'catatan' => 'nullable|string|max:255',
        ]);

        $masuk = $data['jam_masuk'] ?? null;
        $pulang = $data['jam_pulang'] ?? null;

        $this->pastikan(
            $data['status'] !== 'hadir' || ! $pulang || $pulang >= $masuk,
            'jam_pulang',
            'Jam pulang harus sama atau sesudah jam masuk pada tanggal yang sama.',
        );

        if (isset($data['id'])) {
            $a = DB::table('staff_attendances')->find($data['id']);
            abort_unless($a, 404);

            $this->pastikan(
                (int) $a->staff_member_id === (int) $data['staff_member_id'] && $a->tanggal === $data['tanggal'],
                'tanggal',
                'Pekerja dan tanggal pada catatan ini bersifat tetap.',
            );
        }

        DB::table('staff_attendances')->upsert([[
            'staff_member_id' => $data['staff_member_id'],
            'tanggal' => $data['tanggal'],
            'status' => $data['status'],
            'jam_masuk' => $data['status'] === 'hadir' ? $masuk : null,
            'jam_pulang' => $data['status'] === 'hadir' ? $pulang : null,
            'catatan' => $data['catatan'] ?? null,
        ]], ['staff_member_id', 'tanggal'], ['status', 'jam_masuk', 'jam_pulang', 'catatan']);

        return $this->redirectSaved('tim', ['tab' => 'absensi']);
    }
}
