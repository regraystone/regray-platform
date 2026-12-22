<?php

namespace Database\Seeders;

use App\Enums\AnswerType;
use App\Enums\ChoiceKind;
use App\Enums\QuestionScope;
use App\Enums\SizeKind;
use App\Models\Choice;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\Service;
use Illuminate\Database\Seeder;
use LogicException;
use RuntimeException;

/**
 * What each service asks, carried over from Regray: the questions, the
 * library of choices they list, their suggested answers, and which services
 * ask which. Run again, it updates them in place. Run it after ServiceSeeder.
 */
class QuestionSeeder extends Seeder
{
    /**
     * Slug, question, where it is answered, how, and what an own answer reads
     * and the line under it. A stone question is a column of the stone row.
     */
    private const array QUESTIONS = [
        [DetailField::QUANTITY, 'How many pieces?', QuestionScope::Stone, AnswerType::Number, null, null],
        [DetailField::SLAB_SIZE, 'Slab size', QuestionScope::Stone, AnswerType::Text, 'Custom size', 'Enter the width and length you need.'],
        [DetailField::THICKNESS, 'Thickness', QuestionScope::Stone, AnswerType::Text, null, null],
        [DetailField::EDGE_PROFILE, 'Edge profile', QuestionScope::Stone, AnswerType::Choice, null, null],
        [DetailField::FINISH, 'Finish', QuestionScope::Stone, AnswerType::Choice, null, null],
        ['area_sqm', 'Project area (sqm)', QuestionScope::Project, AnswerType::Number, 'Custom area', 'Enter your project area in square metres.'],
        [DetailField::SIZE, 'Furniture size', QuestionScope::Project, AnswerType::Text, 'Custom size', 'Enter your desired size.'],
        ['seaters', 'Number of seaters', QuestionScope::Project, AnswerType::Number, 'Custom number', 'Enter how many seats you need.'],
        [DetailField::TABLE_SHAPE, 'Table shape', QuestionScope::Project, AnswerType::Choice, null, null],
        ['table_base_design_center', 'Center table base design', QuestionScope::Project, AnswerType::Choice, null, null],
        ['table_base_design_side', 'Side table base design', QuestionScope::Project, AnswerType::Choice, null, null],
        ['table_base_design_dining', 'Dining table base design', QuestionScope::Project, AnswerType::Choice, null, null],
        ['waterfall_effect', 'Waterfall effect', QuestionScope::Project, AnswerType::Boolean, null, null],
        ['fascia', 'Fascia', QuestionScope::Project, AnswerType::Boolean, null, null],
        ['bookmatch', 'Bookmatch', QuestionScope::Project, AnswerType::Choice, null, null],
    ];

    /** Sample answers beside a number or text question: value, and a note. */
    private const array SUGGESTIONS = [
        'area_sqm' => [['1', null], ['2', null], ['5', null], ['10', null]],
        DetailField::SIZE => [['60 x 60 cm', null], ['80 x 80 cm', null], ['100 x 100 cm', null], ['120 x 120 cm', null], ['150 x 150 cm', null]],
        'seaters' => [['6', '0.9m x 1.8m'], ['8', '1.0m x 2.2m'], ['12', '1.2m x 2.8m']],
    ];

    /** The library of choices: slug, name, kind, how a table of the shape is measured, description. */
    private const array CHOICES = [
        ['rectangular', 'Rectangular', null, SizeKind::WidthLength, 'The classic long table. Seats the most people along its sides and suits long rooms.'],
        ['round', 'Round', null, SizeKind::Diameter, 'No corners, so everyone faces each other. Best for small groups and square rooms.'],
        ['oval', 'Oval', null, SizeKind::WidthLength, 'The length of a rectangle with softened ends, so it is easier to walk around.'],
        ['square', 'Square', null, SizeKind::WidthLength, 'Equal sides for an even, close setting. Suits square rooms and small groups.'],
        ['rounded-rectangle', 'Rounded Rectangle', null, SizeKind::WidthLength, 'A rectangle with rounded corners: the same seating, gentler on hips and walkways.'],
        ['organic', 'Organic / Freeform', null, null, 'A flowing, irregular outline that follows the stone or your design, for a sculptural look.'],
        ['custom-shape', 'Custom Shape', ChoiceKind::Custom, null, 'Have a shape in mind? Describe it and we will work it out with you.'],
        ['not-sure', 'Not sure yet, advise me', ChoiceKind::Advisory, null, 'We will recommend one that suits your room and how you use it.'],
        ['sphere-accent-pedestal', 'Sphere Accent Pedestal', null, null, 'A curved pedestal beside a polished sphere, under a ring that holds the top. A sculptural centrepiece.'],
        ['u-base', 'U-Base', null, null, 'One arched panel that flares at the floor, open in the middle. Light-looking, with a clear view under the top.'],
        ['half-moon', 'Half Moon', null, null, 'A pair of half-round columns, flat side in. Clean and modern under a long or oval top.'],
        ['custom-design', 'Custom Design', ChoiceKind::Custom, null, 'Have a base in mind? Describe it and we will design it with you.'],
        ['c-legs-v1', 'C-Legs V1', null, null, 'A C-shaped frame in black that slides under a sofa, so the top sits over your lap.'],
        ['c-legs-v2', 'C-Legs V2', null, null, 'The same C-shaped frame in brass, for a warmer, softer look beside a sofa or bed.'],
        ['cylindrical-pedestal', 'Cylindrical Pedestal', null, null, 'A slim cylinder on a round foot with a sphere accent. Compact, for a small round top.'],
        ['hourglass-v2', 'Hourglass V2', null, null, 'Faceted panels that pinch at the middle like an hourglass. A sturdy, sculptural side table.'],
        ['diamond', 'Diamond', null, null, 'A pair of faceted, diamond-section columns on steel feet. Strong support under a long top.'],
        ['close-cage', 'Close Cage', null, null, 'A pair of open cages of stacked bars. Architectural, with steady support at each end.'],
        ['tubular-v1', 'Tubular V1', null, null, 'A slim rectangular frame of square tubes. Minimal, with legroom along both sides.'],
        ['tubular-v2', 'Tubular V2', null, null, 'The tubular frame with crossed bracing along its length, for a bolder, trestle-like look.'],
        ['x-base-v1', 'X-Base V1', null, null, 'Four fins that cross in an X, in a warm metal finish. A single base for a round or square top.'],
        ['x-base-v2', 'X-Base V2', null, null, 'The crossed X-base in a dark finish, for a bolder, architectural look.'],
        ['clover-v1', 'Clover V1', null, null, 'Four rounded lobes in a dark polished finish. A single sculptural base, ideal under a round top.'],
        ['clover-v2', 'Clover V2', null, null, 'The clover base in polished brass, for a warm, statement centrepiece.'],
        ['y-base', 'Y-Base', null, null, 'Three fins that meet in a Y. A single base that leaves legroom all around.'],
        ['hourglass-v1', 'Hourglass V1', null, null, 'Curved panels that pinch at the middle, on a round foot. A pedestal for a round dining top.'],
        ['no-bookmatch', 'No bookmatch', null, null, 'The slabs are laid one after another, each with its own natural veining.'],
        ['bookmatch-vertical', 'Vertical', null, null, 'Two slabs from the same block, opened like a book side by side, so the veins mirror each other. Depends on matching slabs in stock and on your wall.'],
        ['bookmatch-horizontal', 'Horizontal', null, null, 'Two slabs from the same block, one above the other, so the veins mirror each other. Depends on matching slabs in stock and on your wall.'],
        ['bookmatch-custom', 'Custom layout', ChoiceKind::Custom, null, 'Have a layout in mind? Describe it and we will work it out with you. Depends on matching slabs in stock and on your wall.'],
    ];

    /** The picture on each choice's card, from Regray, on the public disk. */
    private const array IMAGES = [
        'rectangular' => 'question-choices/11a89a838eee51dc81bce3d3a356fef4.jpg',
        'round' => 'question-choices/c6087ab94cd1474f4e92727f0f0e2240.jpg',
        'oval' => 'question-choices/0d1f7d9974b52d2f99d9a7f6b065d18a.jpg',
        'square' => 'question-choices/1a2b82c3d4e67d70bc0910db4fb104e5.jpg',
        'rounded-rectangle' => 'question-choices/e9aeae29047a7f6362f16abcdebdf313.jpg',
        'organic' => 'question-choices/1a08d65bfa27ca46f99685c7bc0e8e4a.jpg',
        'sphere-accent-pedestal' => 'question-choices/700f38ecf9c2e65d4676967303924044.jpg',
        'u-base' => 'question-choices/f0f2b8e6a82e4d9b9424537c84935f04.jpg',
        'half-moon' => 'question-choices/98ef8163023fbf0a5360f2ce8cb66fed.jpg',
        'c-legs-v1' => 'question-choices/9ab33da52cced2c01686b459a63b3dea.jpg',
        'c-legs-v2' => 'question-choices/dc9084aa8f1f5b78e81dca38fa5771a5.jpg',
        'cylindrical-pedestal' => 'question-choices/d10426636a40d7745007036e885eb718.jpg',
        'hourglass-v2' => 'question-choices/8f2c88b2ec5a86f3ca06945ea8135d94.jpg',
        'diamond' => 'question-choices/11c1fb975bd0c2d2782938c345cae961.jpg',
        'close-cage' => 'question-choices/de03674ee6c1ef5dd94589c0a1318b92.jpg',
        'tubular-v1' => 'question-choices/d1f04c36d235a8f9f6595e849822dff8.jpg',
        'tubular-v2' => 'question-choices/adf33c75e17cb5330737b1c549e71975.jpg',
        'x-base-v1' => 'question-choices/768b736608b236eed3c5e2ec434342ae.jpg',
        'x-base-v2' => 'question-choices/3af0ba8e2fef9dfa9a626a24cb2aece5.jpg',
        'clover-v1' => 'question-choices/8025c7b3e7cbbaf8325a5e54621035d7.jpg',
        'clover-v2' => 'question-choices/49816b04ab21e365f44f1fafc9e7223a.jpg',
        'y-base' => 'question-choices/de3b5f52b6ec6726f8ae4077e352d324.jpg',
        'hourglass-v1' => 'question-choices/eba8e1c79fe4a8ee70b56e18894f3ebd.jpg',
        'no-bookmatch' => 'question-choices/2d5ea04b119eac0cd3fd1b753c4b745d.jpg',
        'bookmatch-vertical' => 'question-choices/0abd3d7ec2dc77b1ec77a01841ec47b8.jpg',
        'bookmatch-horizontal' => 'question-choices/ae4b26383a5ef8b7e46d7bfe69088698.jpg',
    ];

    /** The choices each list question lists, in order. Edge profile and finish list their own tables. */
    private const array OPTIONS = [
        DetailField::TABLE_SHAPE => ['rectangular', 'round', 'oval', 'square', 'rounded-rectangle', 'organic', 'custom-shape', 'not-sure'],
        'table_base_design_center' => ['sphere-accent-pedestal', 'u-base', 'half-moon', 'custom-design', 'not-sure'],
        'table_base_design_side' => ['c-legs-v1', 'c-legs-v2', 'cylindrical-pedestal', 'hourglass-v2', 'custom-design', 'not-sure'],
        'table_base_design_dining' => ['diamond', 'close-cage', 'tubular-v1', 'tubular-v2', 'x-base-v1', 'x-base-v2', 'clover-v1', 'clover-v2', 'y-base', 'hourglass-v1', 'custom-design', 'not-sure'],
        'bookmatch' => ['no-bookmatch', 'bookmatch-vertical', 'bookmatch-horizontal', 'bookmatch-custom'],
    ];

    /** What each service asks, in order, and whether it has to be answered. */
    private const array SERVICES = [
        // Slabs supplied alone may come uncut: the edge is asked, not required.
        'slab-supply-only' => [DetailField::QUANTITY => true, DetailField::SLAB_SIZE => true, DetailField::THICKNESS => true, DetailField::EDGE_PROFILE => false, DetailField::FINISH => true],
        'slab-supply-and-installation' => [DetailField::QUANTITY => true, DetailField::SLAB_SIZE => true, DetailField::THICKNESS => true, DetailField::EDGE_PROFILE => true, DetailField::FINISH => true],
        'installation-only' => [],
        'wall-cladding' => [DetailField::FINISH => true, 'bookmatch' => false],
        'countertop-backsplash' => [DetailField::EDGE_PROFILE => true, DetailField::FINISH => true, 'fascia' => true],
        'flooring' => [DetailField::FINISH => true],
        'staircase' => [DetailField::EDGE_PROFILE => true, DetailField::FINISH => true],
        'kitchen-islands' => [DetailField::EDGE_PROFILE => true, DetailField::FINISH => true, 'waterfall_effect' => true],
        'lavatories' => [DetailField::EDGE_PROFILE => true, DetailField::FINISH => true],
        'reception-area' => [DetailField::EDGE_PROFILE => true, DetailField::FINISH => true, 'bookmatch' => false],
        'center-tables' => [DetailField::TABLE_SHAPE => true, 'table_base_design_center' => true, DetailField::SIZE => true, 'seaters' => true, DetailField::EDGE_PROFILE => true, DetailField::FINISH => true],
        'side-tables' => [DetailField::TABLE_SHAPE => true, 'table_base_design_side' => true, DetailField::SIZE => true, 'seaters' => true, DetailField::EDGE_PROFILE => true, DetailField::FINISH => true],
        'dining-tables' => [DetailField::TABLE_SHAPE => true, 'table_base_design_dining' => true, 'seaters' => true, DetailField::EDGE_PROFILE => true, DetailField::FINISH => true],
        'other-customized-furniture' => [DetailField::SIZE => true, DetailField::FINISH => true],
    ];

    public function run(): void
    {
        $choices = [];

        foreach (self::CHOICES as $order => [$slug, $name, $kind, $sizeKind, $description]) {
            $choices[$slug] = Choice::query()->updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'kind' => $kind,
                'size_kind' => $sizeKind,
                'description' => $description,
                'image_file_id' => isset(self::IMAGES[$slug]) ? CatalogSeeder::file(self::IMAGES[$slug])->id : null,
                'sort_order' => $order,
            ])->id;
        }

        $ids = [];

        foreach (self::QUESTIONS as $order => [$slug, $name, $scope, $type, $customLabel, $customHint]) {
            $question = DetailField::query()->updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'scope' => $scope,
                'answer_type' => $type,
                // A number or text question takes an own answer, except a thickness, picked from the stone's.
                'allows_custom' => in_array($type, [AnswerType::Number, AnswerType::Text], true) && $slug !== DetailField::THICKNESS,
                'custom_label' => $customLabel,
                'custom_hint' => $customHint,
                'sort_order' => $order,
            ]);
            $ids[$slug] = $question->id;

            $listed = [];

            foreach (self::OPTIONS[$slug] ?? [] as $position => $choice) {
                $listed[] = DetailFieldOption::query()->updateOrCreate(
                    ['detail_field_id' => $question->id, 'choice_id' => $choices[$choice] ?? throw new RuntimeException("The choice {$choice} listed for {$slug} is not in the library.")],
                    ['sort_order' => $position, 'archived_at' => null],
                )->id;
            }

            // A choice no longer listed is taken off, as sent answers may hold it.
            $question->options()->whereKeyNot($listed)->update(['archived_at' => now()]);

            $question->suggestions()->delete();

            foreach (self::SUGGESTIONS[$slug] ?? [] as $position => [$value, $note]) {
                $question->suggestions()->create(['value' => $value, 'note' => $note, 'sort_order' => $position]);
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
