<?php

namespace App\Catalog\Lists;

use App\Models\Finish;

/**
 * The finishes a stone type comes in and an inquiry asks for, such as Honed.
 *
 * @extends StoneOptionList<Finish>
 */
class FinishList extends StoneOptionList
{
    public string $folder = 'finishes';

    protected bool $isOnPieces = true;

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
}
