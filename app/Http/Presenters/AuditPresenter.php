<?php

namespace App\Http\Presenters;

use App\Enums\BookingStatus;
use App\Enums\ConversationType;
use App\Enums\InquiryStatus;
use App\Enums\LeadStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestType;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\AuditLogValue;
use App\Models\Client;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\Installer;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\StockItem;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Entries of the audit log in plain words. The histories are those of docs/system-documentation.md. */
class AuditPresenter
{
    /** The histories that can have entries so far. */
    public const array KINDS = [
        'status' => 'Status',
        'approval' => 'Approval',
        'quotation' => 'Quotation',
        'payment' => 'Payment',
        'schedule' => 'Schedule',
        'inquiry' => 'Inquiry and lead',
        'inventory' => 'Inventory',
        'file' => 'File',
        'chat' => 'Chat',
        'account' => 'Account',
        'catalog' => 'Catalog',
        'loyalty' => 'Loyalty',
    ];

    /** The history of each event. Any other event belongs to "Inquiry and lead". */
    public const array EVENTS = [
        'status' => ['inquiry.status_changed', 'payment.status_changed'],
        'approval' => [
            'quotation.approved', 'quotation.returned', 'quotation.accepted', 'quotation.changes_asked', 'quotation.declined',
            'site_visit.confirmed', 'site_visit.another_date', 'schedule.approved', 'schedule.another_date', 'backup.named', 'backup.ended',
            'refund.approved', 'refund.declined', 'order.verified',
        ],
        'quotation' => ['quotation.created', 'quotation.submitted', 'quotation.withdrawn'],
        'payment' => [
            'payment.requested', 'payment.request_cancelled', 'payment.recorded', 'payment.confirmed', 'payment.corrected', 'payment.reminded',
            'refund.requested', 'refund.paid',
        ],
        'schedule' => [
            'booking.created', 'booking.assigned', 'booking.approved', 'booking.declined', 'booking.moved', 'booking.cancelled', 'booking.attended', 'booking.missed', 'booking.expired',
            'site_visit.booked', 'site_visit.moved', 'site_visit.cancelled', 'site_visit.visited',
            'installer.added', 'installer.updated', 'installer.assigned', 'installer.lead', 'installer.removed', 'installer.reassigned', 'installer.checked', 'installer.unchecked',
            'schedule.sent', 'installer.dates', 'installer.change_requested', 'project.started', 'project.start_undone', 'project.finished', 'project.finish_undone',
        ],
        'inventory' => [
            'stock.received', 'stock.adjusted', 'stock.moved', 'stock.updated', 'stock.returned', 'stock.damaged', 'stock.returns_checked', 'supply.created', 'supply.updated',
            'stone.created', 'stone.updated', 'furniture.updated', 'furniture.archived',
            'materials.released', 'materials.confirmed', 'supply.returned',
            'preorder.ordered', 'preorder.date_changed', 'preorder.arrived', 'preorder.reordered',
        ],
        'file' => ['file.added', 'file.replaced', 'file.removed'],
        'chat' => ['chat.member_added', 'chat.member_removed', 'chat.message_edited', 'chat.message_deleted'],
        'account' => [
            'account.signed_in', 'account.terms_accepted', 'account.email_switch_changed', 'account.password_changed',
            'account.updated', 'account.deactivated', 'account.reactivated', 'account.deleted',
            'account.created', 'account.password_reset', 'account.two_factor_off', 'role.permissions_changed', 'settings.changed', 'legal.published', 'legal.drafted',
            'account.signed_out', 'system.task_retried', 'system.task_dismissed', 'system.backup_asked',
        ],
        'catalog' => [
            'catalog.created', 'catalog.updated', 'catalog.switched', 'catalog.archived', 'catalog.restored', 'catalog.checked',
            'price.added', 'price.removed', 'holiday.added', 'holiday.removed', 'holiday.archived', 'holiday.restored',
        ],
        'loyalty' => ['points.opened', 'points.opening_removed'],
    ];

    private const array TONES = [
        'status' => 'blue',
        'approval' => 'green',
        'quotation' => 'violet',
        'payment' => 'green',
        'schedule' => 'amber',
        'inventory' => 'violet',
        'inquiry' => 'sky',
        'file' => 'slate',
        'chat' => 'yellow',
        'account' => 'rose',
        'catalog' => 'slate',
        'loyalty' => 'amber',
    ];

    private const array FIELDS = [
        'status' => 'Status',
        'lead_status' => 'Lead',
        'owner' => 'Lead owner',
        'sales' => 'Sales person',
        'draftsman' => 'Draftsman',
        'role' => 'Role',
        'name' => 'Name',
        'email' => 'Email',
        'phone' => 'Phone',
        'account' => 'Account',
        'added' => 'Added',
        'removed' => 'Removed',
        'price' => 'Price',
        'unit' => 'Unit',
        'effective_from' => 'Starts on',
        'date' => 'Date',
        'version' => 'Version',
        'terms' => 'Quotation terms',
        'points' => 'Points',
        'points.value' => 'A point is worth (₱)',
        'points.minimum' => 'Fewest points used',
        'lifetime_from' => 'Lifetime purchases from (₱)',
        'rate' => 'Earns back (%)',
        'from_tier' => 'From tier',
        'files.per_project' => 'Files for each project',
        'files.largest_mb' => 'Largest file (MB)',
        'files.message_mb' => 'Most in one chat message (MB)',
        'starts_at' => 'Date and time',
        'minutes' => 'Duration',
        'is_on' => 'Emails',
        'from' => 'First day',
        'to' => 'Last day',
        'property_type' => 'Property type',
        'delivery_method' => 'How they get it',
        'target_date' => 'Target date',
        'method' => 'Paid by',
        'received' => 'Date received',
        'received_total' => 'Kept by Regray',
        'type' => 'For',
        'step' => 'Step',
        'answered_at' => 'Client said yes',
        'note' => 'Note for operations',
        'number' => 'Job order',
        'installer' => 'Installer',
        'project' => 'Project',
        'is_lead' => 'Lead installer',
        'lead' => 'Lead installer',
        'is_active' => 'Working with Regray',
        'supply' => 'Supply',
        'installers' => 'Installers',
        'supplies' => 'Supplies',
        'quantity' => 'Quantity',
        'codes' => 'Numbers',
        'stock' => 'Stock',
        'available' => 'Available',
        'location' => 'Location',
        'low_stock_level' => 'Low-stock level',
        'stone' => 'Stone',
        'slabs' => 'Slabs',
        'item' => 'Item',
        'expected_at' => 'Expected arrival',
        'replacement' => 'Replacement',
        'back' => 'Back to stock',
        'damaged' => 'Damaged',
        'image_file_id' => 'Picture',
        'logo_file_id' => 'Logo',
        'cover_file_id' => 'Cover',
        'images' => 'Pictures',
        'sort_order' => 'Display order',
        'is_advisory' => '“Advise me” choice',
        'is_backlit' => 'Can be backlit',
        'website_url' => 'Website',
        'stone_type' => 'Stone type',
        'stone_types' => 'Stone types',
        'furniture_type' => 'Furniture type',
        'table_shape' => 'Table shape',
        'table_base_design' => 'Table base design',
        'size_note' => 'Size note',
        'service_type' => 'Service type',
        'requires_stones' => 'Needs stones',
        'delivery_note' => 'Delivery line',
        'schedule_note' => 'Date line',
        'lead_days' => 'Lead time in days',
        'asks_property_type' => 'Asks residential or commercial',
        'offers_backlit' => 'Offers backlit',
        'is_application' => 'Is an application',
        'has_applications' => 'Asks which application',
        'answer_type' => 'Answer type',
        'scope' => 'Answered',
        'custom_label' => 'What the own answer reads',
        'custom_hint' => 'The line under it',
        'size_kind' => 'How a size is asked',
        'completed_year' => 'Year completed',
        'is_published' => 'Published',
        'needs_check' => 'Waiting to be checked',
        'switched_on' => 'Switched on',
        'person' => 'Person',
        'device' => 'Device',
        'task' => 'Task',
    ];

    public static function kind(string $event): string
    {
        foreach (self::EVENTS as $kind => $events) {
            if (in_array($event, $events, true)) {
                return $kind;
            }
        }

        return 'inquiry';
    }

    /**
     * What happened, and the main detail of it. Needs values.
     *
     * @return array{0: string, 1: string|null}
     */
    public static function describe(AuditLog $log): array
    {
        $old = $log->values->pluck('old_value', 'field');
        $new = $log->values->pluck('new_value', 'field');
        $revision = $new['revision'] ?? $old['revision'] ?? '';
        $total = isset($new['total']) ? 'Total '.Money::pesos($new['total']) : null;
        $starts = $new['starts_at'] ?? $old['starts_at'] ?? null;
        $at = $starts === null ? null : self::value($log->event, 'starts_at', $starts);
        $file = $new['file'] ?? $old['file'] ?? '';
        $number = $new['number'] ?? '';
        $installer = $new['installer'] ?? $old['installer'] ?? '';
        $project = $new['project'] ?? '';
        // The owner's backup, or the Administrator, decides under their own name.
        $owner = in_array($log->role, [null, 'owner'], true) ? 'by the owner' : 'for the owner';

        $amount = isset($new['amount']) ? Money::pesos($new['amount']) : null;
        $balance = isset($new['balance']) ? 'Balance '.Money::pesos($new['balance']) : '';
        $method = self::value($log->event, 'method', $new['method'] ?? null) ?? '';
        $type = self::value($log->event, 'type', $new['type'] ?? $old['type'] ?? null);
        // An answer the Records Coordinator recorded for a client with no account.
        $given = isset($new['answered_at']) ? 'Given outside the app on '.self::value($log->event, 'answered_at', $new['answered_at']).', with proof' : null;

        // Older entries do not keep the name of what was switched.
        $item = $new['item'] ?? $new['name'] ?? $old['name'] ?? (self::kind($log->event) === 'catalog' ? $log->subject?->getAttribute('name') : null);

        return match ($log->event) {
            'inquiry.created' => ['Inquiry received', null],
            'inquiry.edited' => ['Details changed', null],
            'inquiry.note_added' => ['Note added', null],
            'inquiry.status_changed' => ['Moved to '.self::value($log->event, 'status', $new['status']), 'From '.self::value($log->event, 'status', $old['status'])],
            'lead.opened' => ['Lead opened', null],
            'lead.claimed' => ['Lead claimed', null],
            'lead.qualified' => ['Lead qualified', "Sales {$new['sales']}, draftsman {$new['draftsman']}"],
            'lead.lost' => ['Lead marked as lost', null],
            'lead.note_added' => ['Follow-up note added', null],
            'client.recorded' => ['Client recorded', $new['name'] ?? null],
            'booking.created' => ['Showroom visit booked', $at],
            'booking.assigned' => ["Showroom visit given to {$new['sales']}", null],
            'booking.approved' => ['Showroom visit approved', $at],
            'booking.declined' => ['Showroom visit declined', $at],
            'booking.moved' => ['Showroom visit moved', $at],
            'booking.cancelled' => ['Showroom visit cancelled', null],
            'booking.attended' => ['Client came to the showroom', null],
            'booking.missed' => ['Client did not come to the showroom', null],
            'booking.expired' => ['Showroom visit expired', null],
            'site_visit.booked' => ['Site visit booked', $at],
            'site_visit.moved' => ['Site visit moved', $at],
            'site_visit.cancelled' => ['Site visit cancelled', $at],
            'site_visit.visited' => ['Site visited', $at],
            'site_visit.confirmed' => ['Site visit confirmed', collect([$at, $given])->filter()->join('. ') ?: null],
            'site_visit.another_date' => ['Another site visit date asked', $at],
            'quotation.created' => ["Quotation {$revision} started", null],
            'quotation.submitted' => ["Quotation {$revision} submitted to the owner", $total],
            'quotation.withdrawn' => ["Quotation {$revision} withdrawn", null],
            'quotation.approved' => ["Quotation {$revision} approved {$owner}", $total],
            'quotation.returned' => ["Quotation {$revision} returned {$owner}", null],
            'quotation.accepted' => ["Quotation {$revision} approved by the client", collect([$total, $given])->filter()->join('. ') ?: null],
            'order.verified' => ['Order checked', 'It goes on to the job order'],
            'job_order.created' => ["Job order {$number} started", null],
            'job_order.issued' => ["Job order {$number} submitted", null],
            'job_order.updated' => ["Job order {$number} updated for {$revision}", null],
            'installer.added' => ["Installer {$new['name']} added", null],
            'installer.updated' => ["Installer {$log->subject?->getAttribute('name')} changed", $log->values->map(fn (AuditLogValue $value): string => self::label($value->field))->implode(', ') ?: null],
            // Since an inquiry has one installer, only the check names a project.
            'installer.assigned' => $project === '' ? ['Installer assigned', $installer] : ["{$installer} assigned to {$project}", ($new['is_lead'] ?? null) === '1' ? 'Lead installer' : null],
            'installer.lead' => ["{$new['lead']} leads {$project}", isset($old['lead']) ? "Instead of {$old['lead']}" : null],
            'installer.removed' => [$project === '' ? "{$installer} taken off" : "{$installer} taken off {$project}", isset($new['lead']) ? "{$new['lead']} leads it now" : null],
            'installer.reassigned' => ["{$new['installer']} replaced {$old['installer']}".($project === '' ? '' : " on {$project}"), null],
            'installer.checked' => ["{$installer} checked {$project}", 'The stone and furniture on the job order'],
            'installer.unchecked' => ["{$installer} still has to check {$project}", null],
            'installer.dates' => ["Dates set for {$installer}".($project === '' ? '' : " on {$project}"), isset($old['dates']) ? "{$old['dates']} to {$new['dates']}" : ($new['dates'] ?? null)],
            'installer.change_requested' => ["Asked to reassign {$installer}".($project === '' ? '' : " on {$project}"), null],
            'schedule.sent' => [($new['schedule'] ?? 'Schedule').' sent to the client', isset($new['delivery']) ? "Delivery {$new['delivery']}" : null],
            'schedule.approved' => [($new['schedule'] ?? 'Schedule').' approved by the client', $given],
            'schedule.another_date' => ['Client asked for another date for '.($new['schedule'] ?? 'the schedule'), null],
            'project.started' => ["{$project} started", null],
            'project.start_undone' => ["Start of {$project} undone", null],
            'project.finish_undone' => ["{$project} is in progress again", 'It was marked finished'],
            'project.finished' => ["{$project} finished", isset($new['photos']) ? $new['photos'].' '.str('photo')->plural((int) $new['photos']) : null],
            'supply.added' => ['Material added', "{$new['supply']} for {$project}"],
            'supply.changed' => ['Material changed', "{$old['supply']} to {$new['supply']} for {$project}"],
            'supply.removed' => ['Material removed', "{$old['supply']} for {$project}"],
            'materials.submitted' => ['Materials list submitted', $new['installers'] ?? null],
            'stock.received' => ["Stock added: {$log->subject?->getAttribute('name')}", collect([$new['quantity'] ?? null, $new['codes'] ?? null])->filter()->join(', ') ?: null],
            'stock.adjusted' => ["Stock counted: {$old['stock']}", isset($new['counted']) ? "{$old['counted']} to {$new['counted']}" : (isset($new['available']) ? "{$old['available']} to {$new['available']}" : null)],
            'stock.updated' => ["Details of {$old['stock']} changed", collect(['label', 'size', 'finish', 'photo', 'photos'])->filter(fn (string $key): bool => isset($new[$key]))->map(fn (string $key): string => isset($old[$key]) ? "{$old[$key]} to {$new[$key]}" : (str_starts_with($key, 'photo') ? 'New photos' : $new[$key]))->join(', ') ?: null],
            'stone.created' => ["New stone added: {$new['name']}", null],
            'stone.updated', 'furniture.updated' => ["Details of {$log->subject?->getAttribute('name')} changed", $log->values->map(fn (AuditLogValue $value): string => self::label($value->field))->implode(', ') ?: null],
            'furniture.archived' => ["{$log->subject?->getAttribute('name')} archived", null],
            'stock.returned' => ["Taken back: {$new['stock']}", "{$new['quantity']} from ".($new['project'] ?? 'the project')],
            'stock.moved' => ["Stock moved: {$old['stock']}", ($old['location'] ?? 'No place').' to '.($new['location'] ?? 'no place')],
            'stock.damaged' => ['Stock marked damaged: '.($old['stock'] ?? $new['stock'] ?? ''), $new['replacement'] ?? ($new['quantity'] ?? null)],
            'stock.returns_checked' => ['Returns checked', 'Back to stock: '.($new['back'] ?? 'Nothing')],
            'supply.created' => ["Supply {$new['name']} added to the inventory", null],
            'supply.updated' => ["Low-stock level of {$log->subject?->getAttribute('name')} changed", ($old['low_stock_level'] ?? 'None').' to '.($new['low_stock_level'] ?? 'none')],
            'materials.released' => ['Released to '.($new['project'] ?? 'the project'), collect([$new['stone'] ?? null, $new['slabs'] ?? null, $new['quantity'] ?? null, $new['supply'] ?? null])->filter()->join(', ') ?: null],
            'materials.confirmed' => ['Materials confirmed with nothing to release', null],
            'supply.returned' => ['Supply taken back', "{$new['supply']} from {$project}"],
            'preorder.ordered' => ["Ordered {$new['item']}", null],
            'preorder.date_changed' => ["New arrival date for {$new['item']}", ($old['expected_at'] ?? 'No date').' to '.$new['expected_at']],
            'preorder.arrived' => ["{$new['item']} arrived", null],
            'preorder.reordered' => ["{$new['item']} to be ordered again", null],
            'quotation.changes_asked' => ["Client asked for changes to {$revision}", null],
            'quotation.declined' => ["Client declined {$revision}", null],
            'payment.requested' => [isset($new['step']) ? "Billing statement sent, {$new['step']}" : ($type ?? 'Payment').' requested', $amount],
            'payment.request_cancelled' => [($type ?? 'Payment').' no longer asked for', isset($old['amount']) ? Money::pesos($old['amount']) : null],
            'payment.recorded' => ["{$method} payment recorded", $amount],
            'payment.confirmed' => ['Payment confirmed', "{$amount} by {$method}. {$balance}"],
            'payment.corrected' => ['Payment corrected', self::value($log->event, 'amount', $old['amount'] ?? null)." to {$amount}. {$balance}"],
            'payment.reminded' => ['Client reminded to pay', $amount],
            'payment.status_changed' => ['Payment status is '.lcfirst((string) self::value($log->event, 'payment_status', $new['payment_status'] ?? null)), isset($old['payment_status']) ? 'From '.lcfirst((string) self::value($log->event, 'payment_status', $old['payment_status'])) : null],
            'refund.requested' => ['Refund requested', $amount],
            'refund.approved' => ["Refund approved {$owner}", $amount],
            'refund.declined' => ["Refund declined {$owner}", $amount],
            'refund.paid' => ['Refund paid', "{$amount} by {$method}"],
            'backup.named' => ["{$new['backup']} named as the owner’s backup", self::value($log->event, 'from', $new['from']).' to '.self::value($log->event, 'to', $new['to'])],
            'backup.ended' => ["{$old['backup']} is no longer the owner’s backup", null],
            'file.added' => ['File added', $file],
            'file.replaced' => ['File replaced', $file],
            'file.removed' => ['File removed', $file],
            'chat.member_added' => ["{$new['member']} joined the chat", null],
            'chat.member_removed' => ["{$old['member']} left the chat", null],
            'chat.message_edited' => ['Message edited', null],
            'chat.message_deleted' => ['Message deleted', null],
            'account.signed_in' => ['Signed in', null],
            'account.terms_accepted' => ['Agreed to the Terms', null],
            'account.email_switch_changed' => ['Emails turned '.lcfirst((string) self::value($log->event, 'is_on', $new['is_on'] ?? null)), null],
            'account.updated' => ['Account details changed', $log->values->map(fn (AuditLogValue $value): string => self::label($value->field))->implode(', ') ?: null],
            'account.created' => ['Account created', self::value($log->event, 'role', $new['role'] ?? null)],
            'account.password_reset' => ['Temporary password given', null],
            'account.two_factor_off' => ['Two-factor turned off', null],
            'role.permissions_changed' => ['Role permissions changed', $log->values->filter(fn (AuditLogValue $value): bool => filled($value->new_value) || filled($value->old_value))
                ->map(fn (AuditLogValue $value): string => self::label($value->field).': '.($value->new_value ?: $value->old_value))->implode('. ') ?: null],
            'lead.reassigned' => ['Lead moved to '.($new['owner'] ?? 'another owner'), isset($old['owner']) ? "From {$old['owner']}" : null],
            'inquiry.staff_replaced' => [($new['sales'] ?? $new['draftsman'] ?? 'Someone').' took over as '.(isset($new['sales']) ? 'sales person' : 'draftsman'), isset($old['sales']) || isset($old['draftsman']) ? 'From '.($old['sales'] ?? $old['draftsman']) : null],
            'client.linked' => ['Client record linked to an account', $new['account'] ?? null],
            'client.link_dismissed' => ['Not the same person as a new account', $old['account'] ?? null],
            'settings.changed' => ['Settings changed', $log->values->map(fn (AuditLogValue $value): string => self::label($value->field))->implode(', ') ?: null],
            'points.opened' => ['Opening points entered', isset($new['points']) ? number_format((int) $new['points']).' points' : null],
            'points.opening_removed' => ['Opening points removed', isset($old['points']) ? number_format((int) $old['points']).' points' : null],
            'legal.drafted' => ['Draft of a legal page saved', $new['version'] ?? null],
            'account.signed_out' => ['Signed out '.($new['person'] ?? 'someone'), $old['device'] ?? null],
            'system.task_retried' => ['Failed task tried again', $new['task'] ?? null],
            'system.task_dismissed' => ['Failed task dismissed', $old['task'] ?? null],
            'system.backup_asked' => ['Backup of the database started', null],
            'legal.published' => ['New version published', $new['version'] ?? null],
            'catalog.created' => ['Added to the catalog', $new['name'] ?? null],
            'catalog.updated' => [$item === null ? 'Catalog item changed' : "{$item} changed", $log->values->map(fn (AuditLogValue $value): string => self::label($value->field))->implode(', ') ?: null],
            'catalog.switched' => [($new['is_active'] ?? null) === '1' ? 'Switched on' : 'Switched off', $item],
            'catalog.archived' => ['Archived', $item],
            'catalog.restored' => ['Brought back from the archive', $item],
            'catalog.checked' => ['Checked and shown on the website', $item],
            'price.added' => ['New price', isset($new['price']) ? "{$new['price']} per {$new['unit']} from {$new['effective_from']}" : null],
            'price.removed' => ['Price taken off', isset($old['price']) ? "{$old['price']} per {$old['unit']}" : null],
            'holiday.added' => ['Holiday added', $new['name'] ?? null],
            'holiday.removed' => ['Holiday removed', $old['name'] ?? null],
            'holiday.archived' => ['Holiday archived', $old['name'] ?? null],
            'holiday.restored' => ['Holiday brought back', $new['name'] ?? null],
            default => [Str::ucfirst(str_replace(['.', '_'], ' ', $log->event)), null],
        };
    }

    /**
     * One entry on the page of the whole system. Needs user, values and
     * subject with what App\Queries\AuditTrail loads.
     *
     * @return array<string, mixed>
     */
    public static function row(AuditLog $log): array
    {
        $kind = self::kind($log->event);
        [$title, $detail] = self::describe($log);
        $values = self::values($log);
        $local = LocalTime::from($log->created_at);
        $since = LocalTime::since($log->created_at);
        $inquiry = self::inquiry($log);
        // A status reads best as "Quoted → For revision".
        $status = $log->event === 'inquiry.status_changed' ? ($values[0] ?? null) : null;

        return [
            'id' => $log->id,
            'kind' => ['label' => $kind === 'inquiry' && str_starts_with($log->event, 'lead.') ? 'Lead' : ($kind === 'inquiry' ? 'Inquiry' : self::KINDS[$kind]), 'tone' => self::TONES[$kind]],
            'title' => $status === null ? $title : 'Inquiry status',
            'detail' => $status === null ? $detail : null,
            'from' => $status['old'] ?? null,
            'to' => $status['new'] ?? null,
            'who' => $log->user_id === null ? 'System' : ($log->user->name ?? 'Deleted account'),
            'role' => $log->user_id === null ? 'Automatic' : self::role($log->role),
            'time' => $local->format('g:i A'),
            'day' => LocalTime::shortDay($log->created_at),
            'heading' => in_array($since, ['today', 'yesterday'], true) ? ucfirst($since) : $local->format('l'),
            'date' => $local->format('M j, Y'),
            'exact' => $local->format('g:i:s A'),
            'ip' => $log->ip_address,
            'values' => $values,
            'reason' => $log->reason,
            'about' => $inquiry->reference ?? self::client($log)->full_name ?? self::other($log),
            'reference' => $inquiry?->reference,
        ];
    }

    /**
     * Every value it keeps, before and after, as people read them.
     *
     * @return list<array{label: string, old: string|null, new: string|null}>
     */
    public static function values(AuditLog $log): array
    {
        $isHidden = $log->subject instanceof Conversation && $log->subject->type !== ConversationType::Inquiry;

        return array_values($log->values
            // Only the group chats are open to the Owner, so nothing from another chat shows here.
            ->reject(fn (AuditLogValue $value): bool => $isHidden && in_array($value->field, ['message', 'files'], true))
            ->map(fn (AuditLogValue $value): array => [
                'label' => $value->field === 'is_active' && self::kind($log->event) === 'catalog' ? 'Switched on' : self::label($value->field),
                'old' => self::value($log->event, $value->field, $value->old_value),
                'new' => self::value($log->event, $value->field, $value->new_value),
            ])->all());
    }

    /** "Records Coordinator", or "Client" for someone with no staff role. */
    public static function role(?string $role): string
    {
        return $role === null ? 'Client' : (Role::tryFrom($role)?->label() ?? Str::ucfirst($role));
    }

    public static function label(string $field): string
    {
        return self::FIELDS[$field] ?? Str::ucfirst(str_replace(['_', '.', ':'], ' ', $field));
    }

    private static function value(string $event, string $field, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($field) {
            'status' => match (true) {
                str_starts_with($event, 'inquiry.') => InquiryStatus::tryFrom($value)?->label(),
                str_starts_with($event, 'lead.') => LeadStatus::tryFrom($value)?->label(),
                str_starts_with($event, 'booking.') => BookingStatus::tryFrom($value)?->label(),
                default => null,
            } ?? $value,
            'lead_status' => LeadStatus::tryFrom($value)?->label() ?? $value,
            'total', 'amount', 'balance', 'received_total' => Money::pesos($value),
            'method' => PaymentMethod::tryFrom($value)?->label() ?? $value,
            'type' => PaymentRequestType::tryFrom($value)?->label() ?? $value,
            'payment_status' => PaymentStatus::tryFrom($value)?->label() ?? $value,
            'role' => Role::tryFrom($value)?->label() ?? $value,
            'received' => LocalTime::shortDay(LocalTime::parse($value)),
            'starts_at', 'answered_at' => LocalTime::day(Carbon::parse($value)).', '.LocalTime::clock(Carbon::parse($value)),
            'from', 'to' => LocalTime::shortDay(LocalTime::parse($value)),
            'minutes' => "{$value} minutes",
            'is_on' => $value === '1' ? 'On' : 'Off',
            'is_lead', 'is_active' => $value === '1' ? 'Yes' : 'No',
            default => $value,
        };
    }

    private static function inquiry(AuditLog $log): ?Inquiry
    {
        return match (true) {
            $log->subject instanceof Inquiry => $log->subject,
            $log->subject instanceof Quotation, $log->subject instanceof SiteVisit, $log->subject instanceof Conversation => $log->subject->inquiry,
            default => null,
        };
    }

    private static function client(AuditLog $log): ?Client
    {
        return match (true) {
            $log->subject instanceof Client => $log->subject,
            $log->subject instanceof Lead, $log->subject instanceof Conversation => $log->subject->client,
            $log->subject instanceof ShowroomBooking => $log->subject->lead->client,
            default => null,
        };
    }

    /** What an entry is about when it is not an inquiry or a client, such as an installer. */
    private static function other(AuditLog $log): ?string
    {
        return match (true) {
            $log->subject instanceof Installer => $log->subject->name,
            $log->subject instanceof Product => $log->subject->name,
            $log->subject instanceof StockItem => $log->subject->title(),
            default => null,
        };
    }
}
