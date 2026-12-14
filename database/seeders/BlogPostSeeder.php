<?php

namespace Database\Seeders;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Services\Landing\BlogMarkdown;
use Illuminate\Database\Seeder;

class BlogPostSeeder extends Seeder
{
    /**
     * Seed five dummy blog posts for local work on the blog: four published on different days and one draft. Safe to
     * run again: a post whose slug already exists is left as it is. Not called by DatabaseSeeder.
     */
    public function run(BlogMarkdown $markdown): void
    {
        foreach ($this->posts() as $index => $post) {
            if (BlogPost::query()->where('slug', $post['slug'])->exists()) {
                continue;
            }

            $isDraft = $index === 4;

            BlogPost::query()->create([
                ...$post,
                'body_html' => $markdown->toHtml($post['body_markdown']),
                'status' => $isDraft ? BlogPostStatus::Draft : BlogPostStatus::Published,
                'published_at' => $isDraft ? null : now()->subDays(3 + ($index * 9))->setTime(9, 0),
            ]);
        }
    }

    /**
     * @return list<array{title: string, slug: string, excerpt: string, body_markdown: string, seo_title: string|null, seo_description: string|null}>
     */
    private function posts(): array
    {
        return [
            [
                'title' => 'Five habits of a calm front desk',
                'slug' => 'five-habits-of-a-calm-front-desk',
                'excerpt' => 'Small routines that stop the morning rush from turning into a queue at reception.',
                'seo_title' => 'Five habits of a calm hotel front desk',
                'seo_description' => 'Simple front desk routines for small hotels and homestays: check the day sheet, pre-assign rooms and settle folios early.',
                'body_markdown' => <<<'MD'
                    A busy front desk is normal. A stressed one is not. Most of the stress comes from work that could have been done an hour earlier.

                    ## 1. Read the day sheet before you open

                    Look at today's arrivals, departures and in-house guests. Note late check-outs and early arrivals.

                    ## 2. Pre-assign rooms

                    Give each arrival a room the night before. Keep connecting rooms for families.

                    ## 3. Settle folios early

                    Post extras as they happen, not at check-out. A guest who sees a clean bill leaves faster.

                    ## 4. Keep one list of open tasks

                    - Late check-out requests
                    - Airport pick-ups
                    - Rooms waiting for housekeeping

                    ## 5. Close the day on time

                    Run the night audit at the same hour every day. The business date moves, and tomorrow starts clean.

                    > A quiet lobby is usually a prepared lobby.
                    MD,
            ],
            [
                'title' => 'How to price your rooms for school holidays',
                'slug' => 'how-to-price-your-rooms-for-school-holidays',
                'excerpt' => 'School holidays fill rooms fast. Set your rates and stay rules early, before the OTAs do it for you.',
                'seo_title' => null,
                'seo_description' => null,
                'body_markdown' => <<<'MD'
                    School holidays in Malaysia bring families who book early and stay longer. Plan your rates at least eight weeks ahead.

                    ## Start from last year

                    Check last year's occupancy for the same weeks. If you were full two weeks before arrival, your rate was too low.

                    ## Set a minimum stay

                    A two-night minimum on Fridays and Saturdays stops single nights from blocking longer stays.

                    | Period | Suggested change |
                    | --- | --- |
                    | Weekdays | +10% |
                    | Weekends | +20%, 2-night minimum |
                    | Public holidays | +30%, 3-night minimum |

                    ## Keep one room in reserve

                    Hold back one room from the OTAs. Sell it direct, close to the date, at your best rate.
                    MD,
            ],
            [
                'title' => 'Direct bookings without the headache',
                'slug' => 'direct-bookings-without-the-headache',
                'excerpt' => 'Every direct booking saves you the OTA commission. Here is how to win more of them.',
                'seo_title' => 'How small hotels can get more direct bookings',
                'seo_description' => 'Practical ways to move guests from OTAs to your own booking website and keep the commission.',
                'body_markdown' => <<<'MD'
                    OTAs bring guests you would not reach alone. But each booking costs you 15% to 20%. Direct bookings keep that money in your property.

                    ## Make the booking page easy

                    Show real photos, clear prices and the total with tax. Guests leave when the price changes at the last step.

                    ## Give a reason to book direct

                    - Free breakfast or late check-out
                    - A small discount for returning guests
                    - Flexible cancellation

                    ## Ask returning guests

                    A guest who stayed once is your cheapest booking. Send a short thank-you message with a link to your booking page.

                    Read more about [rate parity](https://en.wikipedia.org/wiki/Rate_parity) before you change your OTA prices.
                    MD,
            ],
            [
                'title' => 'A housekeeping checklist that actually gets used',
                'slug' => 'a-housekeeping-checklist-that-actually-gets-used',
                'excerpt' => 'Long checklists get skipped. Short ones, in the right order, get done.',
                'seo_title' => null,
                'seo_description' => null,
                'body_markdown' => <<<'MD'
                    The best checklist fits on one screen and follows the way your team already walks through a room.

                    ## Order matters

                    1. Strip the bed and remove rubbish
                    2. Clean the bathroom
                    3. Make the bed
                    4. Dust from top to bottom
                    5. Restock amenities
                    6. Floor last

                    ## Mark the room, not the person

                    Update the room status as soon as it is clean. The front desk sees it at once and can check in the next guest.

                    ## Report faults on the spot

                    A dripping tap noticed today is a cheap repair. Noticed by a guest, it is a bad review.
                    MD,
            ],
            [
                'title' => 'What we are building next',
                'slug' => 'what-we-are-building-next',
                'excerpt' => 'A short look at what is coming to Estatell in the next few months.',
                'seo_title' => null,
                'seo_description' => null,
                'body_markdown' => <<<'MD'
                    This is a draft. It is not shown on the public blog.

                    ## Coming soon

                    - Better reports for owners
                    - More booking website templates
                    - Faster night audit

                    We will share dates once they are firm.
                    MD,
            ],
        ];
    }
}
