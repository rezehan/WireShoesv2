<?php

namespace App\Http\Requests\Staff;

use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderItemStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && in_array($user->role, [User::ROLE_ADMIN, User::ROLE_KASIR, User::ROLE_TEKNISI], true)
            && $user->hasVerifiedEmail();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'status_pengerjaan' => ['required', Rule::in(OrderItem::STATUS_PENGERJAAN_LIST)],
            'teknisi_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('jabatan', 'teknisi')],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
