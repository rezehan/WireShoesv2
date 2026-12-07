<?php

namespace App\Http\Requests\Staff;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnOrderToCenterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isAdminAtauKasir() && $user->hasVerifiedEmail();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['required', 'integer', 'distinct'],
            'alasan' => ['required', 'string', 'min:3', 'max:255'],
            'posisi_tujuan' => ['nullable', Rule::in([Order::POSISI_DI_CABANG_MASUK, Order::POSISI_MENUJU_PUSAT])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'item_ids.required' => 'Pilih minimal satu treatment yang bermasalah.',
            'item_ids.min' => 'Pilih minimal satu treatment yang bermasalah.',
            'alasan.required' => 'Isi catatan alasan retur ke pusat.',
            'alasan.min' => 'Alasan retur minimal 3 karakter.',
        ];
    }
}
