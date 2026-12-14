<?php

namespace App\Http\Requests\Admin;

use App\Enums\BlogPostPublishRefusal;
use App\Models\BlogPost;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Publish a blog post now, or schedule it when `publish_at` is given. `publish_at` comes from a `datetime-local` field in
 * Malaysia time. The `can:admin` route middleware authorizes this request.
 */
class PublishBlogPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ];
    }

    /**
     * A time that is too soon shows under the field. PublishBlogPost checks it again.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $publishAt = $this->publishAt();

            if ($publishAt !== null && $publishAt->lt(now()->addMinutes(BlogPost::SCHEDULE_LEAD_MINUTES))) {
                $validator->errors()->add('publish_at', BlogPostPublishRefusal::TooSoon->message());
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'publish_at.date_format' => __('Pick a date and a time.'),
        ];
    }

    /**
     * The scheduled time in UTC, or null to publish now.
     */
    public function publishAt(): ?CarbonImmutable
    {
        if (! $this->filled('publish_at')) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->string('publish_at')->toString(), BlogPost::TIME_ZONE)?->utc();
    }
}
