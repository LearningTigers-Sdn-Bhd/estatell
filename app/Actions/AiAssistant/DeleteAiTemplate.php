<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a template and every version of it. Returns false, writing nothing, for Default and for a template that any
 * property's version is based on. See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
class DeleteAiTemplate
{
    public function __invoke(User $admin, AiTemplate $template): bool
    {
        return DB::transaction(function () use ($admin, $template): bool {
            $template = AiTemplate::query()->lockForUpdate()->findOrFail($template->id);

            if ($template->key === AiTemplate::DEFAULT_KEY || self::isInUse($template)) {
                return false;
            }

            activity()
                ->performedOn($template)
                ->causedBy($admin)
                ->event('ai-template.deleted')
                ->withProperties(['key' => $template->key, 'name' => $template->name])
                ->log('AI template deleted');

            $template->versions()->delete();
            $template->delete();

            return true;
        });
    }

    public static function isInUse(AiTemplate $template): bool
    {
        return AiRuleVersion::query()
            ->whereNotNull('property_id')
            ->whereIn('based_on_version_id', $template->versions()->select('id'))
            ->exists();
    }
}
