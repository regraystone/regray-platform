<?php

namespace App\Http\Presenters;

use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\ClientLinks;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Illuminate\Support\Collection;

/** Clients as the Administrator's Client list shows them. */
class ClientPresenter
{
    /**
     * Needs what ClientList::page() loads.
     *
     * @param  array{record: Client, account: Client, by: non-empty-list<string>}|null  $match
     * @return array<string, mixed>
     */
    public static function row(Client $client, ?array $match, User $viewer): array
    {
        $lead = $client->lead;
        $open = $client->inquiries->filter(fn (Inquiry $inquiry): bool => in_array($inquiry->status, InquiryStatus::open(), true));

        return [
            'id' => $client->id,
            'name' => $client->full_name,
            'since' => self::day($client),
            'about' => match (true) {
                $lead === null => 'No lead yet',
                $lead->owner === null => 'Unclaimed lead',
                default => "Lead of {$lead->owner->name}",
            },
            'phone' => self::phone($client),
            'email' => $client->contact(ContactType::Email) ?? $client->user?->email,
            'has_account' => $client->user_id !== null,
            'owner' => $lead?->owner?->only(['id', 'name']),
            'lead_id' => $lead?->id,
            'open' => self::references($open),
            'inquiries' => self::references($client->inquiries),
            'chat_id' => $lead === null ? null : LeadPresenter::chat($lead, $viewer),
            'match' => $match === null ? null : self::match($client, $match),
        ];
    }

    /**
     * The client on file beside the new account, which holds what they already did with it.
     *
     * @param  array{record: Client, account: Client, by: non-empty-list<string>}  $match
     * @return array<string, mixed>
     */
    private static function match(Client $record, array $match): array
    {
        ['account' => $account, 'by' => $by] = $match;

        return [
            'user_id' => $account->user_id,
            'name' => $account->user?->name,
            'email' => $account->user?->email,
            'phone' => self::phone($account),
            'same' => $by,
            'added' => self::day($account),
            'inquiries' => self::references($account->inquiries),
            'has_chat' => $account->teamChat !== null,
            'opens_chat' => $record->inquiries->contains(fn (Inquiry $inquiry): bool => ClientLinks::opensChat($record, $inquiry)),
        ];
    }

    private static function day(Client $client): string
    {
        return LocalTime::from($client->created_at)->format('M j, Y');
    }

    private static function phone(Client $client): ?string
    {
        $phone = $client->contact(ContactType::Phone);

        return $phone === null ? null : PhoneNumber::display($phone);
    }

    /**
     * @param  Collection<int, Inquiry>  $inquiries
     * @return list<string>
     */
    private static function references(Collection $inquiries): array
    {
        return array_values($inquiries->sortByDesc('id')->pluck('reference')->all());
    }
}
