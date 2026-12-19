<?php

namespace Database\Seeders;

use App\Models\QuotationTermTemplate;
use Illuminate\Database\Seeder;

/**
 * The other terms new quotations start from, in the wording of Regray's
 * quotation template. The payment scheme is left out, since each quotation has
 * its own. Only fills an empty table, so edited wording is never put back.
 */
class QuotationTermSeeder extends Seeder
{
    /** A line that starts with "- " is a point under the one above it. */
    private const array TERMS = [
        "Delivery time:\n- 30 to 45 days (indent order)\n- 10 to 20 days (on hand)",
        'All delivery works should be supervised by duly authorized personnel of the buyer, to assure safe delivery.',
        'Additional charges may apply for manpower, mobilization and delivery.',
        "The personnel assigned to the boom truck are the driver and 2 helpers only. The drop-off area must be reachable by boom truck. The client has these options:\n- Option 1: The client unloads the items with their own staff of at least 6 persons, with the guidance of three members of the Regray delivery team.\n- Option 2: If the client asks for additional manpower, a rate of PHP 800.00 per head will be collected.",
        "Projects outside Metro Manila. These must be discussed right away and noted in the contract:\n- Transportation of workers is on the account of the client. The client can book their flights. If Regray books them, the client advances all payments.\n- Accommodation of workers is on the account of the client.\n- Food (optional).",
        'Discounts given while this quotation is valid will be re-evaluated if they are not availed of during that period.',
        "Payments can be settled by check or by bank deposit to:\n- BDO account name: REGRAY STONES AND FURNITURES CORPORATION\n- BDO account number: 005408022665",
    ];

    public function run(): void
    {
        if (QuotationTermTemplate::query()->exists()) {
            return;
        }

        foreach (self::TERMS as $index => $body) {
            QuotationTermTemplate::create(['position' => $index + 1, 'body' => $body]);
        }
    }
}
