<?php

namespace App\Services;

use App\Enums\OfferStatus;
use App\Exceptions\EscrowException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OfferService
{
    public function make(User $user, Conversation $conversation, Product $product, int $amountCents): Message
    {
        return DB::transaction(function () use ($user, $conversation, $product, $amountCents): Message {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());
            $sellerId = (int) $product->user_id;
            $participants = $conversation->users()->pluck('users.id')->map(fn ($id) => (int) $id);

            $this->ensure($participants->contains($user->id) && $participants->contains($sellerId), 'Ponuku môžeš poslať len predajcovi tohto inzerátu.');
            $this->ensure(! $product->isSold() && ! $product->reservingOrder(), 'Tento inzerát už nie je dostupný.');

            if ($user->id === $sellerId) {
                $this->ensure(
                    $conversation->messages()->where('product_id', $product->id)->whereNotNull('offer_cents')->where('user_id', '!=', $sellerId)->exists(),
                    'Protiponuku môžeš poslať, až keď ti kupujúci ponúkne cenu.',
                );
            }

            $price = $product->priceCents();
            $minimum = (int) ceil($price * (int) config('marketplace.offer_min_percent') / 100);

            $this->ensure($amountCents < $price, 'Ponuka musí byť nižšia ako cena inzerátu.');
            $this->ensure($amountCents >= max($minimum, 50), 'Najnižšia ponuka je '.$this->money(max($minimum, 50)).'.');

            $conversation->messages()->where('product_id', $product->id)->where('offer_status', OfferStatus::Pending)
                ->update(['offer_status' => OfferStatus::Replaced, 'offer_responded_at' => now()]);

            $message = $conversation->messages()->create([
                'user_id' => $user->id,
                'body' => '',
                'product_id' => $product->id,
                'offer_cents' => $amountCents,
                'offer_status' => OfferStatus::Pending,
            ]);
            $conversation->forceFill(['last_message_at' => $message->created_at])->save();

            return $message;
        });
    }

    public function accept(User $user, Message $offer): Message
    {
        return $this->respond($user, $offer, OfferStatus::Accepted);
    }

    public function decline(User $user, Message $offer): Message
    {
        return $this->respond($user, $offer, OfferStatus::Declined);
    }

    public function acceptedOfferFor(User $buyer, Product $product): ?Message
    {
        if ((int) $buyer->id === (int) $product->user_id) {
            return null;
        }

        return Message::query()
            ->where('product_id', $product->id)
            ->where('offer_status', OfferStatus::Accepted)
            ->where('offer_responded_at', '>=', now()->subHours((int) config('marketplace.offer_valid_hours')))
            ->whereHas('conversation.users', fn ($query) => $query->where('users.id', $buyer->id))
            ->latest('offer_responded_at')
            ->first();
    }

    private function respond(User $user, Message $offer, OfferStatus $answer): Message
    {
        return DB::transaction(function () use ($user, $offer, $answer): Message {
            $offer = Message::query()->with('product')->lockForUpdate()->findOrFail($offer->getKey());
            $isParticipant = $offer->conversation->users()->whereKey($user->id)->exists();

            $this->ensure($offer->isOffer() && $isParticipant && (int) $offer->user_id !== (int) $user->id, 'Na túto ponuku nemôžeš odpovedať.');
            $this->ensure($offer->offer_status === OfferStatus::Pending, 'Na túto ponuku už niekto odpovedal.');

            if ($answer === OfferStatus::Accepted) {
                $this->ensure($offer->product && ! $offer->product->isSold(), 'Tento inzerát už nie je dostupný.');
            }

            $offer->forceFill(['offer_status' => $answer, 'offer_responded_at' => now()])->save();
            $offer->conversation->forceFill(['last_message_at' => now()])->save();

            return $offer;
        });
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new EscrowException($message);
        }
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ').' €';
    }
}
