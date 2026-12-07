<?php

namespace App\Http\Controllers\Staff;

use App\Http\Requests\Staff\ReturnOrderToCenterRequest;
use App\Http\Requests\Staff\UpdateOrderItemStatusRequest;
use App\Http\Requests\Staff\UpdateOrderPositionRequest;
use App\Services\Staff\OrderWorkflowService;
use Illuminate\Http\RedirectResponse;

class OrderWorkflowController extends StaffController
{
    public function __construct(private readonly OrderWorkflowService $workflow) {}

    public function updateItemStatus(UpdateOrderItemStatusRequest $request): RedirectResponse
    {
        $this->workflow->updateItemStatus($request->validated(), $request->user());

        return back()->with('dashboard_pesan', 'Status treatment berhasil diperbarui.');
    }

    public function updatePosition(UpdateOrderPositionRequest $request): RedirectResponse
    {
        $this->workflow->updatePosition($request->validated(), $request->user());

        return back()->with('dashboard_pesan', 'Posisi barang berhasil diperbarui.');
    }

    public function returnToCenter(ReturnOrderToCenterRequest $request): RedirectResponse
    {
        $orderId = $this->workflow->returnToCenter($request->validated(), $request->user());

        return redirect()->route('staff.pesanan', ['id' => $orderId])
            ->with('dashboard_pesan', 'Pesanan dikembalikan ke pusat untuk pengerjaan ulang.');
    }
}
