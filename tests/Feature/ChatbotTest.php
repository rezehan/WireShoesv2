<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatbotTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_receives_reply_grounded_in_active_services(): void
    {
        Service::create([
            'nama' => 'Cuci',
            'harga' => 20000,
            'estimasi_hari' => 3,
            'aktif' => true,
        ]);

        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-flash-lite-latest',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Untuk cuci sepatu, tarif awalnya Rp20.000 dengan estimasi 3 hari.'],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $this->postJson('/chatbot', [
            'message' => 'Berapa harga cuci sepatu?',
            'history' => [
                ['role' => 'user', 'text' => 'Halo'],
                ['role' => 'model', 'text' => 'Halo, ada yang bisa dibantu?'],
            ],
        ])
            ->assertOk()
            ->assertJson([
                'reply' => 'Untuk cuci sepatu, tarif awalnya Rp20.000 dengan estimasi 3 hari.',
            ]);

        Http::assertSent(function (Request $request): bool {
            $instruction = $request['system_instruction']['parts'][0]['text'] ?? '';

            return $request->hasHeader('x-goog-api-key', 'test-gemini-key')
                && str_contains($request->url(), 'models/gemini-flash-lite-latest:generateContent')
                && str_contains($instruction, 'Cuci: tarif awal Rp20.000')
                && str_contains($instruction, 'Pengunjung belum login')
                && count($request['contents']) === 3;
        });
    }

    public function test_logged_in_customer_context_only_includes_own_orders(): void
    {
        $service = Service::create(['nama' => 'Reparasi', 'harga' => 35000, 'estimasi_hari' => 5, 'aktif' => true]);
        $status = WorkStatus::create(['nama' => 'Diproses', 'urutan' => 2]);

        $userA = User::factory()->create(['role' => User::ROLE_PELANGGAN, 'firebase_uid' => 'uid-a']);
        $userB = User::factory()->create(['role' => User::ROLE_PELANGGAN, 'firebase_uid' => 'uid-b']);

        $orderA = Order::buatDenganNomorUnik($userA->ensureCustomer(), [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_DIPROSES,
            'tanggal_masuk' => now(),
            'dibuat_oleh' => $userA->id,
        ]);
        $orderA->items()->create([
            'service_id' => $service->id,
            'harga' => 40000,
            'status_id' => $status->id,
        ]);

        $orderB = Order::buatDenganNomorUnik($userB->ensureCustomer(), [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_DIPROSES,
            'tanggal_masuk' => now(),
            'dibuat_oleh' => $userB->id,
        ]);
        $orderB->items()->create([
            'service_id' => $service->id,
            'harga' => 55000,
            'status_id' => $status->id,
        ]);

        config(['services.gemini.api_key' => 'test-gemini-key']);
        Http::preventStrayRequests();
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Pesanan Anda sedang diproses.']]]],
                ],
            ]),
        ]);

        $this->actingAsFirebase($userA)
            ->postJson('/chatbot', ['message' => 'Status pesanan saya bagaimana?'])
            ->assertOk()
            ->assertJson(['reply' => 'Pesanan Anda sedang diproses.']);

        Http::assertSent(function (Request $request) use ($orderA, $orderB): bool {
            $instruction = $request['system_instruction']['parts'][0]['text'] ?? '';

            return str_contains($instruction, $orderA->nomor_pesanan)
                && ! str_contains($instruction, $orderB->nomor_pesanan);
        });
    }

    public function test_rejects_empty_or_too_long_message(): void
    {
        Http::preventStrayRequests();

        $this->postJson('/chatbot', ['message' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');

        $this->postJson('/chatbot', ['message' => str_repeat('a', 501)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');
    }

    public function test_returns_503_when_api_key_is_missing_or_upstream_fails(): void
    {
        Http::preventStrayRequests();

        config(['services.gemini.api_key' => '']);

        $this->postJson('/chatbot', ['message' => 'Halo'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Asisten AI belum diaktifkan. Hubungi admin untuk mengisi GEMINI_API_KEY.');

        config(['services.gemini.api_key' => 'test-gemini-key']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'quota'], 429),
        ]);

        $this->postJson('/chatbot', ['message' => 'Halo'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Asisten AI sedang sibuk. Tunggu sebentar lalu coba lagi.');
    }

    public function test_falls_back_to_secondary_model_when_primary_returns_503(): void
    {
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.8-flash',
            'services.gemini.fallback_model' => 'gemini-3.1-flash-lite',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent' => Http::response(['error' => 'overloaded'], 503),
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Jawaban dari model cadangan.']]]],
                ],
            ]),
        ]);

        $this->postJson('/chatbot', ['message' => 'Halo'])
            ->assertOk()
            ->assertJson(['reply' => 'Jawaban dari model cadangan.']);
    }
}
