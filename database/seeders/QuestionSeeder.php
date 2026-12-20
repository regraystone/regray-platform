<?php

namespace Database\Seeders;

use App\Enums\AnswerType;
use App\Models\DetailField;
use App\Models\Service;
use Illuminate\Database\Seeder;
use LogicException;

/**
 * What each service asks about a project, carried over from Regray. The
 * questions about a stone itself, such as its finish, are part of the stone.
 * Run again, it updates them in place. Run it after ServiceSeeder.
 */
class QuestionSeeder extends Seeder
{
    /** Slug, question, how it is answered, hint. */
    private const array QUESTIONS = [
        ['table_shape', 'Table shape', AnswerType::Choice, null],
        ['table_base_design_center', 'Center table base design', AnswerType::Choice, null],
        ['table_base_design_side', 'Side table base design', AnswerType::Choice, null],
        ['table_base_design_dining', 'Dining table base design', AnswerType::Choice, null],
        ['size', 'Furniture size', AnswerType::Text, 'For example 60 x 60 cm or 150 x 150 cm.'],
        ['seaters', 'Number of seaters', AnswerType::Number, '6 seats take about 0.9 x 1.8 m, 8 take 1.0 x 2.2 m, and 12 take 1.2 x 2.8 m.'],
        ['waterfall_effect', 'Waterfall effect', AnswerType::Boolean, null],
        ['fascia', 'Fascia', AnswerType::Boolean, null],
        ['bookmatch', 'Bookmatch', AnswerType::Choice, 'Whether the slabs mirror each other’s veins.'],
    ];

    private const array CUSTOM_DESIGN = ['custom-design', 'Custom design', 'Describe the base they have in mind.'];

    private const array NOT_SURE = ['not-sure', 'Not sure yet, advise me', 'Regray will recommend one.'];

    /** The choices of a question: slug, name, description. Slugs that start with "custom" ask to describe it. */
    private const array OPTIONS = [
        'table_shape' => [
            ['rectangular', 'Rectangular', 'Seats the most people along its sides and suits long rooms.'],
            ['round', 'Round', 'No corners, so everyone faces each other. Best for small groups and square rooms.'],
            ['oval', 'Oval', 'The length of a rectangle with softened ends.'],
            ['square', 'Square', 'Equal sides. Suits square rooms and small groups.'],
            ['rounded-rectangle', 'Rounded rectangle', 'A rectangle with rounded corners.'],
            ['organic', 'Organic or freeform', 'A flowing outline that follows the stone or the design.'],
            ['custom-shape', 'Custom shape', 'Describe the shape they have in mind.'],
            self::NOT_SURE,
        ],
        'table_base_design_center' => [
            ['sphere-accent-pedestal', 'Sphere Accent Pedestal', 'A curved pedestal beside a polished sphere, under a ring that holds the top.'],
            ['u-base', 'U-Base', 'One arched panel that flares at the floor, open in the middle.'],
            ['half-moon', 'Half Moon', 'A pair of half-round columns, flat side in.'],
            self::CUSTOM_DESIGN,
            self::NOT_SURE,
        ],
        'table_base_design_side' => [
            ['c-legs-v1', 'C-Legs V1', 'A C-shaped frame in black that slides under a sofa.'],
            ['c-legs-v2', 'C-Legs V2', 'The same C-shaped frame in brass.'],
            ['cylindrical-pedestal', 'Cylindrical Pedestal', 'A slim cylinder on a round foot with a sphere accent.'],
            ['hourglass-v2', 'Hourglass V2', 'Faceted panels that pinch at the middle.'],
            self::CUSTOM_DESIGN,
            self::NOT_SURE,
        ],
        'table_base_design_dining' => [
            ['diamond', 'Diamond', 'A pair of faceted, diamond-section columns on steel feet.'],
            ['close-cage', 'Close Cage', 'A pair of open cages of stacked bars.'],
            ['tubular-v1', 'Tubular V1', 'A slim rectangular frame of square tubes.'],
            ['tubular-v2', 'Tubular V2', 'The tubular frame with crossed bracing along its length.'],
            ['x-base-v1', 'X-Base V1', 'Four fins that cross in an X, in a warm metal finish.'],
            ['x-base-v2', 'X-Base V2', 'The crossed X-base in a dark finish.'],
            ['clover-v1', 'Clover V1', 'Four rounded lobes in a dark polished finish.'],
            ['clover-v2', 'Clover V2', 'The clover base in polished brass.'],
            ['y-base', 'Y-Base', 'Three fins that meet in a Y, with legroom all around.'],
            ['hourglass-v1', 'Hourglass V1', 'Curved panels that pinch at the middle, on a round foot.'],
            self::CUSTOM_DESIGN,
            self::NOT_SURE,
        ],
        'bookmatch' => [
            ['no-bookmatch', 'No bookmatch', 'The slabs are laid one after another, each with its own veining.'],
            ['bookmatch-vertical', 'Vertical', 'Two slabs side by side, so the veins mirror each other.'],
            ['bookmatch-horizontal', 'Horizontal', 'Two slabs one above the other, so the veins mirror each other.'],
            ['custom-layout', 'Custom layout', 'Describe the layout they have in mind.'],
        ],
    ];

    /** What each service asks, in order, and whether it has to be answered. */
    private const array SERVICES = [
        'wall-cladding' => ['bookmatch' => false],
        'countertop-backsplash' => ['fascia' => true],
        'kitchen-islands' => ['waterfall_effect' => true],
        'reception-area' => ['bookmatch' => false],
        'center-tables' => ['table_shape' => true, 'table_base_design_center' => true, 'size' => true, 'seaters' => true],
        'side-tables' => ['table_shape' => true, 'table_base_design_side' => true, 'size' => true, 'seaters' => true],
        'dining-tables' => ['table_shape' => true, 'table_base_design_dining' => true, 'seaters' => true],
        'other-customized-furniture' => ['size' => true],
    ];

    public function run(): void
    {
        $ids = [];

        foreach (self::QUESTIONS as $order => [$slug, $name, $type, $hint]) {
            $question = DetailField::query()->updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'answer_type' => $type,
                'hint' => $hint,
                'sort_order' => $order,
            ]);
            $ids[$slug] = $question->id;

            foreach (self::OPTIONS[$slug] ?? [] as $position => [$optionSlug, $optionName, $description]) {
                $question->options()->updateOrCreate(['slug' => $optionSlug], [
                    'name' => $optionName,
                    'description' => $description,
                    'is_custom' => str_starts_with($optionSlug, 'custom'),
                    'sort_order' => $position,
                ]);
            }
        }

        foreach (self::SERVICES as $slug => $questions) {
            $rows = [];

            foreach (array_keys($questions) as $order => $question) {
                $rows[$ids[$question] ?? throw new LogicException("No question named {$question}.")] = ['is_required' => $questions[$question], 'sort_order' => $order];
            }

            Service::query()->where('slug', $slug)->firstOrFail()->questions()->sync($rows);
        }
    }
}
