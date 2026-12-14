<?php

namespace App\Http\Requests\Admin;

use App\Models\BlogPost;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One image, for the cover or the post body. The `can:admin` route middleware authorizes this request.
 */
class UploadBlogPostImageRequest extends FormRequest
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
            'image' => ['required', 'file', 'mimetypes:'.implode(',', BlogPost::IMAGE_MIME_TYPES), 'extensions:'.implode(',', BlogPost::IMAGE_EXTENSIONS), 'max:'.BlogPost::IMAGE_MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.mimetypes' => __('The image must be a JPEG, PNG or WebP file.'),
            'image.extensions' => __('The image must be a JPEG, PNG or WebP file.'),
            'image.max' => __('The image must be 5 MB or smaller.'),
        ];
    }
}
