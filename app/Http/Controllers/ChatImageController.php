<?php

namespace App\Http\Controllers;

use App\Models\Message;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatImageController extends Controller
{
    public function __invoke(Request $request, Message $message, int $index): StreamedResponse
    {
        abort_unless($message->conversation->users()->whereKey($request->user()->id)->exists(), 404);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');

        $path = $message->images[$index] ?? null;
        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->response($path, headers: ['Cache-Control' => 'private, max-age=86400']);
    }
}
