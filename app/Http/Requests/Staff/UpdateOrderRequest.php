<?php

namespace App\Http\Requests\Staff;

use App\Services\Staff\OrderManagementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isAdminAtauKasir() && $user->hasVerifiedEmail();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id' => 'required|integer',
            'status' => ['required', Rule::in(array_keys(OrderManagementService::TRANSISI))],
            'teknisi_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('jabatan', 'teknisi')],
            'kurir_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('jabatan', 'kurir')],
            'estimasi_selesai' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'estimasi_antar' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'serah' => ['nullable', 'in:antar,ambil'],
        ];
    }
}
