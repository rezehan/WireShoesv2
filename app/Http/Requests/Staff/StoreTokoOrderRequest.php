<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTokoOrderRequest extends FormRequest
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
            'nama' => ['required', 'string', 'max:100'],
            'no_telepon' => ['required', 'string', 'max:20', 'regex:/^[+0-9][0-9 ()-]*$/'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('aktif', true)],
            'service_id' => ['required_without:sepatu', 'nullable', 'integer', 'min:1'],
            'sepatu' => ['required_without:service_id', 'nullable', 'array', 'min:1', 'max:20'],
            'sepatu.*.label_sepatu' => ['required', 'string', 'max:100'],
            'sepatu.*.warna' => ['nullable', 'string', 'max:50'],
            'sepatu.*.catatan' => ['nullable', 'string', 'max:500'],
            'sepatu.*.service_ids' => ['required', 'array', 'min:1'],
            'sepatu.*.service_ids.*' => ['required', 'integer', 'min:1'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
