<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use InteractsWithMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
    }

    public function test_message_seller_button_opens_the_conversation_about_the_listing(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product();

        $this->actingAs($buyer)->get(route('product.show', $product->slug))->assertOk()->assertSee('Napísať predajcovi');

        Livewire::actingAs($buyer)->test('chat')
            ->dispatch('chat-open', userId: $product->user_id, productId: $product->id)
            ->assertSet('open', true)
            ->assertSet('productId', $product->id)
            ->assertSee($product->name)
            ->assertSee('Ponúknuť cenu');

        $this->assertNotNull(Conversation::between($buyer, $product->user));
    }

    public function test_guest_is_sent_to_login_to_message_the_seller(): void
    {
        $product = $this->product();

        $this->get(route('product.show', $product->slug))->assertOk()->assertSee(route('login'));
    }

    public function test_photos_are_sent_and_shown_only_to_the_conversation(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $conversation = Conversation::between($me, $other);

        Livewire::actingAs($me)->test('chat')
            ->set('open', true)
            ->call('openConversation', $conversation->id)
            ->set('photos', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')])
            ->call('send')
            ->assertHasNoErrors();

        $message = $conversation->messages()->sole();
        $this->assertCount(2, $message->images);
        $this->assertTrue(Storage::disk('local')->exists($message->images[0]));

        $this->actingAs($other)->get(route('chat.image', [$message, 0]))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('chat.image', [$message, 0]))->assertNotFound();
    }

    public function test_messages_are_encrypted_in_the_database(): void
    {
        $me = User::factory()->create();
        $conversation = Conversation::between($me, User::factory()->create());

        Livewire::actingAs($me)->test('chat')
            ->set('open', true)
            ->call('openConversation', $conversation->id)
            ->set('body', 'Moje tajné číslo je 0900 123 456')
            ->call('send');

        $stored = DB::table('messages')->value('body');
        $this->assertStringNotContainsString('tajné', $stored);
        $this->assertSame('Moje tajné číslo je 0900 123 456', $conversation->messages()->sole()->body);
    }

    public function test_only_images_can_be_sent(): void
    {
        $me = User::factory()->create();
        $conversation = Conversation::between($me, User::factory()->create());

        Livewire::actingAs($me)->test('chat')
            ->set('open', true)
            ->call('openConversation', $conversation->id)
            ->set('photos', [UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])
            ->assertHasErrors('photos.0');

        $this->assertSame(0, $conversation->messages()->count());
    }
}
