<?php

namespace App\Catalog\Lists;

use App\Models\Finish;
use App\Models\StockItem;
use Illuminate\Database\Eloquent\Model;

/**
 * The finishes a stone type comes in and an inquiry asks for, such as Honed.
 *
 * @extends StoneOptionList<Finish>
 */
class FinishList extends StoneOptionList
{
    public string $folder = 'finishes';

    public function title(): string
    {
        return 'Finishes';
    }

    public function singular(): string
    {
        return 'finish';
    }

    public function subtitle(): string
    {
        return 'The finishes a stone type comes in and an inquiry asks for.';
    }

    public function model(): string
    {
        return Finish::class;
    }

    protected function relation(): string
    {
        return 'finishes';
    }

    protected function itemColumn(): string
    {
        return 'finish_id';
    }

    /** A piece in stock that has the finish uses it too. */
    public function usage(Model $item): ?string
    {
        $pieces = StockItem::query()->where('finish_id', $item->id)->count();

        return parent::usage($item) ?? ($pieces === 0 ? null : self::count($pieces, 'piece').' in stock '.($pieces === 1 ? 'has' : 'have').' it');
    }
}
