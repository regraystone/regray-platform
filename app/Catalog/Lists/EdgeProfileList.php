<?php

namespace App\Catalog\Lists;

use App\Models\EdgeProfile;

/**
 * The edges a stone type is cut with and an inquiry asks for, such as Full Bullnose.
 *
 * @extends StoneOptionList<EdgeProfile>
 */
class EdgeProfileList extends StoneOptionList
{
    public string $folder = 'edge-profiles';

    public function title(): string
    {
        return 'Edge profiles';
    }

    public function singular(): string
    {
        return 'edge profile';
    }

    public function subtitle(): string
    {
        return 'The edges a stone type is cut with and an inquiry asks for.';
    }

    public function model(): string
    {
        return EdgeProfile::class;
    }

    protected function relation(): string
    {
        return 'edgeProfiles';
    }

    protected function itemColumn(): string
    {
        return 'edge_profile_id';
    }
}
