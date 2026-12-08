<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Notification;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class LiveChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_draft_is_read_only_and_only_its_owner_and_support_can_use_the_thread(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $kasir = $this->admin('kasir');
        $owner = $this->admin('owner');
        $finance = $this->admin('finance');
        $product = Produk::create([
            'nama_produk' => 'Batik Tulis', 'harga' => 200000, 'harga_diskon' => 150000,
            'kategori' => 'Pria', 'is_active' => true,
        ]);
        $photo = $product->photos()->create(['path' => 'assets/photoProduct/fixture.jpg']);
        $product->forceFill(['id_gambar_produk' => $photo->id])->save();

        $this->getJson('/api/v1/chat?product_id='.$product->id)->assertUnauthorized();
        $this->as($customer)->getJson('/api/v1/chat?product_id='.$product->id)
            ->assertOk()->assertJsonPath('data.draftProduct.name', 'Batik Tulis')
            ->assertJsonPath('data.chat', null);
        $this->assertDatabaseCount('chats', 0);
        $this->assertDatabaseCount('chat_messages', 0);

        $this->postJson('/api/v1/chat/send', ['message' => '   '])->assertUnprocessable();
        $data = ['product_id' => $product->id, 'client_id' => (string) Str::uuid()];
        $response = $this->postJson('/api/v1/chat/send', $data)->assertOk()
            ->assertJsonPath('message.product.name', 'Batik Tulis')->assertJsonPath('message.message', '');
        $this->assertEquals(150000, $response->json('message.product.price'));
        $this->assertStringEndsWith('/assets/photoProduct/fixture.jpg', $response->json('message.product.image_url'));
        $thread = $response->json('chat_id');
        $first = $response->json('message.id');
        $this->postJson('/api/v1/chat/send', $data)->assertOk()->assertJsonPath('message.id', $first);
        $this->assertDatabaseCount('chat_messages', 1);
        $this->as($customer)->postJson('/api/v1/chat/send', [
            'chat_id' => $thread, 'product_id' => $product->id, 'message' => "Tersedia M?\nBagaimana bahannya?",
        ])->assertOk();
        $messageUrl = '/api/v1/chat/'.$thread.'/messages';

        $this->as($other)->getJson($messageUrl)->assertForbidden();
        $this->getJson('/api/v1/chat?chat_id='.$thread)->assertForbidden();
        $this->postJson('/api/v1/chat/send', ['chat_id' => $thread, 'message' => 'Pesan uji'])->assertForbidden();
        $this->as($finance)->getJson('/api/v1/admin/live-chat/'.$thread.'/messages')->assertForbidden();
        $this->as($kasir)->getJson('/api/v1/admin/live-chat/'.$thread.'/messages?last_message_id='.$first)
            ->assertOk()->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.message', "Tersedia M?\nBagaimana bahannya?")
            ->assertJsonPath('messages.0.product.id', $product->id);
        $this->as($owner)->postJson('/api/v1/admin/live-chat/send', ['chat_id' => $thread, 'message' => 'Masih tersedia.'])
            ->assertOk();
        $this->as($kasir)->getJson('/api/v1/admin/live-chat/'.$thread.'/messages')->assertOk()
            ->assertJsonPath('messages.2.is_admin', true);

        $this->as($customer)->getJson($messageUrl)->assertOk()->assertJsonPath('messages.2.message', 'Masih tersedia.');
        $this->postJson('/api/v1/chat/'.$thread.'/close')->assertOk();
        $this->getJson('/api/v1/chat?chat_id='.$thread)->assertOk()->assertJsonPath('data.archive', true)
            ->assertJsonCount(3, 'data.messages.items');
        $this->postJson('/api/v1/chat/send', ['chat_id' => $thread, 'message' => 'Uji penutupan'])->assertUnprocessable();
        $this->assertDatabaseHas('notifications', ['type' => 'chat', 'user_id' => $kasir->id]);
        $this->assertDatabaseMissing('notifications', ['type' => 'chat', 'user_id' => $finance->id]);
    }

    public function test_broadcast_is_saved_once_for_each_customer_and_arrives_in_chat(): void
    {
        Mail::fake();
        $customer = User::factory()->create();
        $member = User::factory()->create(['is_member' => true, 'membership_status' => 'active']);
        $kasir = $this->admin('kasir');
        $finance = $this->admin('finance');

        $first = $this->as($customer)->postJson('/api/v1/chat/send', ['message' => 'Pertanyaan awal'])
            ->assertOk()->json();
        $this->postJson('/api/v1/chat/'.$first['chat_id'].'/close')->assertOk();

        $path = '/api/v1/admin/membership-broadcast';
        $payload = ['request_id' => (string) Str::uuid(), 'title' => 'Promo Batik', 'message' => 'Promo akhir pekan.'];
        $this->as($finance)->postJson($path, $payload)->assertForbidden();
        $this->as($kasir)->postJson($path, [...$payload, 'message' => ''])->assertUnprocessable();
        $this->getJson($path)->assertOk()->assertJsonPath('data.recipientCount', 2);
        $this->postJson($path, $payload)->assertOk();
        $this->postJson($path, $payload)->assertOk();
        $this->assertDatabaseCount('chat_broadcasts', 1);
        $this->assertDatabaseHas('chat_broadcasts', ['sender_id' => $kasir->id, 'recipient_count' => 2]);
        $this->assertSame(2, ChatMessage::whereNotNull('broadcast_id')->count());
        $this->assertFalse(Chat::whereIn('user_id', [$kasir->id, $finance->id])->exists());

        $this->as($customer)->getJson('/api/v1/chat/messages?known_chat_id='.$first['chat_id'].'&last_message_id=999')
            ->assertOk()->assertJsonPath('messages.0.promo_title', 'Promo Batik');
        $this->as($member)->getJson('/api/v1/chat')->assertOk()
            ->assertJsonPath('data.messages.items.0.message', 'Promo akhir pekan.');
        $this->assertSame(1, Notification::where('type', 'chat')->where('user_id', $kasir->id)->count());
        Mail::assertNothingSent();
    }

    private function admin(string $role): User
    {
        return User::factory()->create(['role' => 'admin', 'admin_role' => $role]);
    }

    private function as(User $user): self
    {
        return $this->withToken($user->createToken('chat-test', ['motifnesia:v1'])->plainTextToken);
    }
}
