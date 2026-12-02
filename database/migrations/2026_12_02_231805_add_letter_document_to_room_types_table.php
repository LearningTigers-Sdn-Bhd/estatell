<?php

use App\Actions\Reservations\SeedConfirmationLetter;
use App\Models\Property;
use App\Services\Property\CountryProfiles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A room type can print its own confirmation letter, else the property default. Every existing property with a
     * type gets its default letter, in its country's languages.
     */
    public function up(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->foreignId('letter_document_id')->nullable()->constrained('terms_documents')->nullOnDelete();
        });

        Property::query()->whereNotNull('type')->orderBy('id')->each(
            fn (Property $property) => app(SeedConfirmationLetter::class)($property, profile: CountryProfiles::for((string) $property->country_code)),
        );
    }

    /**
     * Reverse the migrations. The letters stay, as documents of their own kind.
     */
    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('letter_document_id');
        });
    }
};
