<?php

namespace App\Livewire\Studio\Concerns;

use App\Bridge\BridgeClient;
use App\Bridge\BridgeException;
use App\Support\ConversationImages;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * What the person puts next to a message: a screenshot pasted or dropped, a
 * log, a PDF. Each goes on to the workspace as soon as it is here, outside the
 * repository, so sending does not wait for it; a picture also stays on Studio's
 * disk, for the chat to show.
 */
trait AttachesFiles
{
    use WithFileUploads;

    public const MAX_ATTACHED = 10;

    /** @var array<int, TemporaryUploadedFile> on their way through Studio */
    public array $uploads = [];

    /** @var list<array{name: string, kept: string, bytes: int, image: bool, file?: string}> in the workspace, waiting for the message */
    #[Locked]
    public array $attached = [];

    public function updatedUploads(): void
    {
        $this->authorize('update', $this->conversation);
        $this->resetErrorBag('attached');

        $uploads = $this->uploads;
        $megabytes = (int) config('studio.attachments.max_mb', 32);

        try {
            $this->validate(['uploads.*' => ['file', 'max:'.$megabytes * 1024]]);

            if (count($this->attached) + count($uploads) > self::MAX_ATTACHED) {
                $this->addError('attached', __('At most :count files with a message.', ['count' => self::MAX_ATTACHED]));

                return;
            }

            foreach ($uploads as $upload) {
                $this->attached[] = $this->keep($upload);
            }
        } catch (ValidationException) {
            $this->addError('attached', __('A file may be :size MB at most.', ['size' => $megabytes]));
        } catch (BridgeException $e) {
            $this->addError('attached', __('Not attached: :reason', ['reason' => $e->getMessage()]));
        } finally {
            $this->uploads = [];

            foreach ($uploads as $upload) {
                rescue(fn () => $upload->delete(), report: false);
            }
        }
    }

    /** Taken back before sending. The copy in the workspace goes with the conversation. */
    public function detach(string $kept): void
    {
        $this->authorize('update', $this->conversation);
        $this->attached = array_values(array_filter($this->attached, fn (array $file) => $file['kept'] !== $kept));
    }

    /**
     * @return array{name: string, kept: string, bytes: int, image: bool, file?: string}
     */
    private function keep(TemporaryUploadedFile $upload): array
    {
        $name = Str::limit(basename(str_replace('\\', '/', $upload->getClientOriginalName())), 120, '') ?: 'file';
        $stream = $upload->readStream();

        if (! is_resource($stream)) {
            throw new BridgeException(__('The upload could not be read.'));
        }

        try {
            $kept = (new BridgeClient($this->conversation->workspace))->attach($this->conversation, $name, $stream);
        } finally {
            // the HTTP client may have closed it already, with the request it was the body of
            rescue(fn () => fclose($stream), report: false);
        }

        // to show it in the chat: only what is a picture by its bytes, and not an enormous one
        $picture = $kept['image'] && $upload->getSize() <= ConversationImages::MAX_BYTES
            ? ConversationImages::keep($this->conversation, (string) $upload->getMimeType(), (string) $upload->get())
            : null;

        return ['name' => $name, 'kept' => $kept['name'], 'bytes' => (int) $kept['bytes'], 'image' => (bool) $kept['image'], ...($picture !== null ? ['file' => $picture['file']] : [])];
    }
}
