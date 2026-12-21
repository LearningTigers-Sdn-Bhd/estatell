# OTA reviews

## Purpose

The hotel reads its Booking.com and Expedia reviews, sees its average scores, and replies, on the **Reviews** page of its Channel Manager (`/p/{code}/channel-manager/reviews`). Built 2026-12-18. The tab is hidden for now, so the page opens only by its address (decided by the user on 2026-12-21). Airbnb reviews are skipped (decided 2026-12-18). It needs the same messages app as [guest messages](10-guest-messages.md#needs).

## Data model

`channel_reviews`: `external_review_id` (unique), `ota`, `ota_reservation_code`, `reservation_id`, `guest_name`, `overall_score` (`decimal(4,1)`, 0 to 10), `content`, `reply`, `replied_at`, `replied_by_user_id`, `reply_error`, `received_at`, `expires_at` (the last moment the OTA takes a reply), and `payload` (the raw provider review, jsonb). The category scores are read from `payload.scores`. A review is linked to the reservation whose booking revision has the same `ota_reservation_code`.

## Flow

1. **Webhook.** A `review` or `updated_review` event queues `SyncChannelReviewJob`, which reads that review and saves it (`StoreChannelReview`).
2. **Poll.** `channels:sync-messages --reviews` runs hourly at :20 and saves the account's 100 newest reviews for properties with the Channel Manager on.
3. **Save.** A known review is updated: a reply written on the OTA extranet shows here too.
4. **Reply.** `ReplyToChannelReview` sends the reply (`POST /reviews/{id}/reply`), keeps it with the staff member and logs `channel.review_replied`. It refuses, without a call, a review that has a reply or whose `expires_at` has passed: the OTAs take one reply. A provider refusal keeps nothing.

Checked on staging on 2026-12-18: Kopi Lane had two Booking.com test reviews (10.0 and 9.0, Vietnamese text, no guest name, reply window 90 days). Both were saved.

## Page

`/p/{code}/channel-manager/reviews`, behind `channels` and `channel.view`. Replying needs `channel.reply`.

| Part    | What it is                                                                                                                                                                                      |
| ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Summary | The average score of all saved reviews, how many, how many wait for a reply, and the average of each category (Cleanliness, Comfort, Facilities, Location, Staff, Value for money, ...) as bars |
| Views   | **All** and **Waiting for a reply** (no reply and the window still open)                                                                                                                        |
| Card    | Score, guest, OTA, date, reservation link, the text, the category scores, the reply with who sent it, the OTA's reply error, and "Reply by {date}"                                              |
| Reply   | A dialog: "Your reply is public on Booking.com. It can be sent once and not changed after."                                                                                                     |

## Not built

- The provider's own score totals (`/scores/{property}` answered 404 on staging): the averages are worked out from the saved reviews.
- Airbnb reviews of guests.
- The admin Channel Manager has no Reviews tab.
