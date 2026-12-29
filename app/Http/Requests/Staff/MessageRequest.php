<?php

namespace App\Http\Requests\Staff;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\PrivateFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A chat message: words, files, or both, and what it replies to. */
class MessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('send', $this->conversation());
    }

    private function conversation(): Conversation
    {
        $conversation = $this->route('conversation');
        assert($conversation instanceof Conversation);

        return $conversation;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'required_without:files', 'string', 'max:5000'],
            'files' => ['array', 'max:'.PrivateFiles::maxFiles()],
            'files.*' => PrivateFiles::rules(),
            'reply_to_id' => ['nullable', 'integer', Rule::exists('messages', 'id')
                ->where('conversation_id', $this->conversation()->id)
                ->where('type', Message::TEXT)
                ->whereNull('deleted_at')],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $bytes = array_sum(array_map(fn (UploadedFile $file): int => (int) $file->getSize(), array_filter((array) $this->file('files'))));

            if ($bytes > PrivateFiles::maxTotalBytes()) {
                $validator->errors()->add('files', 'One message can hold up to '.(PrivateFiles::maxTotalBytes() / 1024 / 1024).' MB of files. Send some of them in another message.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required_without' => 'Write a message first.',
            'reply_to_id.exists' => 'The message you are replying to is gone.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['files.*' => 'file'];
    }
}
