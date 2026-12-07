<?php

namespace App\Http\Requests\Staff;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderPositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isStaf() && $user->hasVerifiedEmail();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'posisi_barang' => ['required', Rule::in(Order::POSISI_LIST)],
            'aksi' => ['nullable', 'string', 'max:50'],
            'kurir_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('jabatan', 'kurir')],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
