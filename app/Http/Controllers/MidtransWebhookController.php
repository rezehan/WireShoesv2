<?php

namespace App\Http\Controllers;

use App\Services\MidtransService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, MidtransService $midtrans): JsonResponse
    {
        try {
            $payment = $midtrans->handleWebhook($request->all());

            return response()->json([
                'message' => 'OK',
                'status' => $payment->status,
            ]);
        } catch (AuthorizationException $error) {
            return response()->json(['message' => $error->getMessage()], 403);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Transaksi pembayaran tidak ditemukan.'], 404);
        } catch (ValidationException $error) {
            return response()->json([
                'message' => 'Payload tidak valid.',
                'errors' => $error->errors(),
            ], 422);
        }
    }
}
