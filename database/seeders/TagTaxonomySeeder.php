<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MediaTag;
use App\Models\Tag;
use App\Models\TagCategory;
use Illuminate\Database\Seeder;

/**
 * Source of truth: docs/tagging schema - Sheet1.csv
 */
class TagTaxonomySeeder extends Seeder
{
    public function run(): void
    {
        $keepCategoryKeys = [];

        foreach ($this->taxonomy() as $categoryData) {
            $tags = $categoryData['tags'];
            unset($categoryData['tags']);

            $keepCategoryKeys[] = $categoryData['key'];

            $category = TagCategory::query()->updateOrCreate(
                ['key' => $categoryData['key']],
                $categoryData,
            );

            $keepTagIds = [];

            foreach ($tags as $tag) {
                $model = Tag::query()->updateOrCreate(
                    [
                        'category_id' => $category->id,
                        'value' => $tag['value'],
                    ],
                    [
                        'label_en' => $tag['label_en'],
                        'label_he' => $tag['label_he'],
                        'synonyms' => $tag['synonyms'] ?? null,
                    ],
                );

                $keepTagIds[] = $model->id;
            }

            $obsoleteTagIds = Tag::query()
                ->where('category_id', $category->id)
                ->when($keepTagIds !== [], fn ($q) => $q->whereNotIn('id', $keepTagIds))
                ->when($keepTagIds === [], fn ($q) => $q)
                ->pluck('id');

            if ($obsoleteTagIds->isNotEmpty()) {
                MediaTag::query()->whereIn('tag_id', $obsoleteTagIds)->delete();
                Tag::query()->whereIn('id', $obsoleteTagIds)->delete();
            }
        }

        $obsoleteCategories = TagCategory::query()
            ->whereNotIn('key', $keepCategoryKeys)
            ->get();

        foreach ($obsoleteCategories as $category) {
            $tagIds = $category->tags()->pluck('id');
            if ($tagIds->isNotEmpty()) {
                MediaTag::query()->whereIn('tag_id', $tagIds)->delete();
                Tag::query()->whereIn('id', $tagIds)->delete();
            }
            $category->delete();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function taxonomy(): array
    {
        return [
            [
                'key' => 'program',
                'label_en' => 'Program / Project',
                'label_he' => 'תוכנית / פרויקט',
                'multi' => false,
                'ai_enabled' => false,
                'tags' => [
                    ['value' => 'fy_program', 'label_en' => 'FY Program', 'label_he' => 'תוכנית שנתית', 'synonyms' => ['FY', 'FYF', 'Full Year', 'Full Year FYF', 'FY Program']],
                    ['value' => 'summer_program', 'label_en' => 'Summer Program', 'label_he' => 'תוכנית קיץ', 'synonyms' => ['SF', 'Summer', 'Summer SF', 'Summer Program', 'Summer Fellowship']],
                    ['value' => 'stem', 'label_en' => 'STEM', 'label_he' => 'STEM', 'synonyms' => ['STEM']],
                    ['value' => 'alumni', 'label_en' => 'Alumni Program', 'label_he' => 'תוכנית בוגרים', 'synonyms' => ['Alumni', 'Alumni Program', 'Alumni Events']],
                    ['value' => 'ambassadors', 'label_en' => 'Ambassadors', 'label_he' => 'שגרירים', 'synonyms' => ['Ambassadors']],
                    ['value' => 'community_activities', 'label_en' => 'Community Activities', 'label_he' => 'פעילויות קהילה', 'synonyms' => ['Community Activities', 'Community']],
                    ['value' => 'bnai_ayish', 'label_en' => 'Bnai Ayish', 'label_he' => 'בני עי״ש', 'synonyms' => ['Bnai Ayish', 'Bnei Ayish']],
                    ['value' => 'we_speak', 'label_en' => 'We Speak', 'label_he' => 'We Speak', 'synonyms' => ['We Speak']],
                    ['value' => 'adult_education', 'label_en' => 'Adult Education', 'label_he' => 'חינוך מבוגרים', 'synonyms' => ['Adult Education']],
                    ['value' => 'talma_plus', 'label_en' => 'TALMA Plus', 'label_he' => 'טלמ״א פלוס', 'synonyms' => ['TALMA Plus']],
                ],
            ],
            [
                'key' => 'category',
                'label_en' => 'Category',
                'label_he' => 'קטגוריה',
                'multi' => false,
                'ai_enabled' => false,
                'tags' => [
                    ['value' => 'staff', 'label_en' => 'Staff', 'label_he' => 'צוות'],
                    ['value' => 'events', 'label_en' => 'Events', 'label_he' => 'אירועים'],
                    ['value' => 'conference', 'label_en' => 'Conference', 'label_he' => 'כנסים', 'synonyms' => ['Conferences']],
                    ['value' => 'marketing', 'label_en' => 'Marketing', 'label_he' => 'שיווק'],
                ],
            ],
            [
                'key' => 'event',
                'label_en' => 'Event',
                'label_he' => 'אירוע',
                'multi' => true,
                'ai_enabled' => false,
                'tags' => [
                    ['value' => 'alons_farewell_celebration', 'label_en' => "Alon's Farewell Celebration", 'label_he' => 'מסיבת פרידה מאלון', 'synonyms' => ["Alon's Farewell Celebration"]],
                    ['value' => 'chanukah_party_2024', 'label_en' => '2024 TALMA Chanukah Party', 'label_he' => 'מסיבת חנוכה 2024', 'synonyms' => ['2024 TALMA Chanukah Party', 'Chanukah Party']],
                    ['value' => 'full_year_apartment_photos', 'label_en' => 'Full Year Apartment Photos', 'label_he' => 'תמונות דירות תוכנית שנתית', 'synonyms' => ['Full Year Apartment Photos', 'Apartment Photos']],
                    ['value' => 'purim', 'label_en' => 'Purim', 'label_he' => 'פורים', 'synonyms' => ['Purim', 'Purim Event']],
                    ['value' => 'talma_growth_week', 'label_en' => 'TALMA Growth Week', 'label_he' => 'שבוע צמיחה טלמ״א', 'synonyms' => ['TALMA Growth Week']],
                    ['value' => 'teacher_of_the_state', 'label_en' => 'Teacher of the State', 'label_he' => 'המורה של המדינה', 'synonyms' => ['Teacher of the State', 'Teachers of the State', 'Teacher of the Year', 'Teachers of the Year']],
                    ['value' => 'team_headshots', 'label_en' => 'Team Headshots', 'label_he' => 'תמונות פרופיל צוות', 'synonyms' => ['Team Headshots']],
                    ['value' => 'wzo_conference_2026', 'label_en' => 'WZO Conference 2026', 'label_he' => 'כנס ההסתדרות הציונית 2026', 'synonyms' => ['WZO Conference 2026', 'WZO Conference']],
                ],
            ],
            [
                'key' => 'location',
                'label_en' => 'Location',
                'label_he' => 'מיקום',
                'multi' => false,
                'ai_enabled' => false,
                'tags' => [
                    ['value' => 'afula', 'label_en' => 'Afula', 'label_he' => 'עפולה', 'synonyms' => ['Afula']],
                    ['value' => 'angola', 'label_en' => 'Angola', 'label_he' => 'אנגולה', 'synonyms' => ['Angola']],
                    ['value' => 'ashkelon', 'label_en' => 'Ashkelon', 'label_he' => 'אשקלון', 'synonyms' => ['Ashkelon']],
                    ['value' => 'beer_sheva', 'label_en' => "Be'er Sheva", 'label_he' => 'באר שבע', 'synonyms' => ["Be'er Sheva", 'Beer Sheva']],
                    ['value' => 'ben_shemen', 'label_en' => 'Ben Shemen', 'label_he' => 'בן שמן', 'synonyms' => ['Ben Shemen']],
                    ['value' => 'bnai_ayish', 'label_en' => 'Bnai Ayish', 'label_he' => 'בני עי״ש', 'synonyms' => ['Bnai Ayish', 'Bnei Ayish']],
                    ['value' => 'eilat', 'label_en' => 'Eilat', 'label_he' => 'אילת', 'synonyms' => ['Eilat']],
                    ['value' => 'haifa', 'label_en' => 'Haifa', 'label_he' => 'חיפה', 'synonyms' => ['Haifa']],
                    ['value' => 'jerusalem', 'label_en' => 'Jerusalem', 'label_he' => 'ירושלים', 'synonyms' => ['Jerusalem', 'Jerusalem East', 'Jerusalem West', 'JLM']],
                    ['value' => 'kiryat_ata', 'label_en' => 'Kiryat Ata', 'label_he' => 'קריית אתא', 'synonyms' => ['Kiryat Ata']],
                    ['value' => 'kseife', 'label_en' => 'Kseife', 'label_he' => 'כסייפה', 'synonyms' => ['Kseife']],
                    ['value' => 'merhavim', 'label_en' => 'Merhavim', 'label_he' => 'מרחבים', 'synonyms' => ['Merhavim']],
                    ['value' => 'mitzpe_ramon', 'label_en' => 'Mitzpe Ramon', 'label_he' => 'מצפה רמון', 'synonyms' => ['Mitzpe Ramon']],
                    ['value' => 'nahariya', 'label_en' => 'Nahariya', 'label_he' => 'נהריה', 'synonyms' => ['Nahariya']],
                    ['value' => 'nof_hagalil', 'label_en' => 'Nof HaGalil', 'label_he' => 'נוף הגליל', 'synonyms' => ['Nof HaGalil']],
                    ['value' => 'nyc', 'label_en' => 'NYC', 'label_he' => 'ניו יורק', 'synonyms' => ['NYC', 'New York']],
                    ['value' => 'ofakim', 'label_en' => 'Ofakim', 'label_he' => 'אופקים', 'synonyms' => ['Ofakim']],
                    ['value' => 'rehovot', 'label_en' => 'Rehovot', 'label_he' => 'רחובות', 'synonyms' => ['Rehovot']],
                    ['value' => 'sderot', 'label_en' => 'Sderot', 'label_he' => 'שדרות', 'synonyms' => ['Sderot']],
                    ['value' => 'shefayim', 'label_en' => 'Shefayim', 'label_he' => 'שפיים', 'synonyms' => ['Shefayim']],
                    ['value' => 'tel_aviv', 'label_en' => 'Tel Aviv', 'label_he' => 'תל אביב', 'synonyms' => ['Tel Aviv', 'TLV']],
                ],
            ],
            [
                'key' => 'people',
                'label_en' => 'People',
                'label_he' => 'אנשים',
                'multi' => true,
                'ai_enabled' => true,
                'tags' => [
                    ['value' => 'children', 'label_en' => 'Children', 'label_he' => 'ילדים'],
                    ['value' => 'teenagers', 'label_en' => 'Teenagers', 'label_he' => 'בני נוער'],
                    ['value' => 'fellows', 'label_en' => 'Fellows', 'label_he' => 'עמיתים'],
                    ['value' => 'israeli_teachers', 'label_en' => 'Israeli Teachers', 'label_he' => 'מורים ישראליים', 'synonyms' => ['Teachers', 'Israeli Teachers']],
                    ['value' => 'staff', 'label_en' => 'Staff', 'label_he' => 'צוות'],
                    ['value' => 'alumni', 'label_en' => 'Alumni', 'label_he' => 'בוגרים'],
                    ['value' => 'parents', 'label_en' => 'Parents', 'label_he' => 'הורים'],
                ],
            ],
            [
                'key' => 'activity',
                'label_en' => 'Activity',
                'label_he' => 'פעילות',
                'multi' => true,
                'ai_enabled' => true,
                'tags' => [
                    ['value' => 'classroom_learning', 'label_en' => 'Classroom Learning', 'label_he' => 'למידה בכיתה'],
                    ['value' => 'group_work', 'label_en' => 'Group Work', 'label_he' => 'עבודה בקבוצות'],
                    ['value' => 'playing', 'label_en' => 'Playing', 'label_he' => 'משחק'],
                    ['value' => 'hiking', 'label_en' => 'Hiking', 'label_he' => 'טיול רגלי'],
                    ['value' => 'volunteering', 'label_en' => 'Volunteering', 'label_he' => 'התנדבות'],
                    ['value' => 'workshop', 'label_en' => 'Workshop', 'label_he' => 'סדנה'],
                    ['value' => 'teaching', 'label_en' => 'Teaching', 'label_he' => 'הוראה'],
                    ['value' => 'staff_activity', 'label_en' => 'Staff Activity', 'label_he' => 'פעילות צוות', 'synonyms' => ['staff activity']],
                ],
            ],
            [
                'key' => 'environment',
                'label_en' => 'Environment',
                'label_he' => 'סביבה',
                'multi' => true,
                'ai_enabled' => true,
                'tags' => [
                    ['value' => 'classroom', 'label_en' => 'Classroom', 'label_he' => 'כיתה'],
                    ['value' => 'outdoors', 'label_en' => 'Outdoors', 'label_he' => 'בחוץ'],
                    ['value' => 'nature', 'label_en' => 'Nature', 'label_he' => 'טבע'],
                    ['value' => 'beach', 'label_en' => 'Beach', 'label_he' => 'חוף'],
                    ['value' => 'schoolyard', 'label_en' => 'Schoolyard', 'label_he' => 'חצר בית ספר'],
                    ['value' => 'office', 'label_en' => 'Office', 'label_he' => 'משרד'],
                    ['value' => 'conference', 'label_en' => 'Conference', 'label_he' => 'כנס'],
                ],
            ],
            [
                'key' => 'composition',
                'label_en' => 'Composition',
                'label_he' => 'קומפוזיציה',
                'multi' => true,
                'ai_enabled' => true,
                'tags' => [
                    ['value' => 'back_view', 'label_en' => 'Back View', 'label_he' => 'מבט מאחור'],
                    ['value' => 'front_view', 'label_en' => 'Front View', 'label_he' => 'מבט מלפנים'],
                    ['value' => 'portrait', 'label_en' => 'Portrait', 'label_he' => 'פורטרט'],
                    ['value' => 'group_photo', 'label_en' => 'Group Photo', 'label_he' => 'תמונה קבוצתית'],
                    ['value' => 'close_up', 'label_en' => 'Close-Up', 'label_he' => 'תקריב', 'synonyms' => ['Close-Up', 'Close Up']],
                    ['value' => 'wide_shot', 'label_en' => 'Wide Shot', 'label_he' => 'צילום רחב'],
                    ['value' => 'vertical', 'label_en' => 'Vertical', 'label_he' => 'אנכי'],
                    ['value' => 'horizontal', 'label_en' => 'Horizontal', 'label_he' => 'אופקי'],
                ],
            ],
            [
                'key' => 'emotion',
                'label_en' => 'Emotion / Atmosphere',
                'label_he' => 'רגש / אווירה',
                'multi' => true,
                'ai_enabled' => true,
                'tags' => [
                    ['value' => 'smiling', 'label_en' => 'Smiling', 'label_he' => 'חיוך'],
                    ['value' => 'laughing', 'label_en' => 'Laughing', 'label_he' => 'צחוק'],
                    ['value' => 'hugging', 'label_en' => 'Hugging', 'label_he' => 'חיבוק'],
                    ['value' => 'focused', 'label_en' => 'Focused', 'label_he' => 'מרוכז'],
                    ['value' => 'celebrating', 'label_en' => 'Celebrating', 'label_he' => 'חגיגה'],
                    ['value' => 'teamwork', 'label_en' => 'Teamwork', 'label_he' => 'עבודת צוות'],
                ],
            ],
            [
                'key' => 'marketing_themes',
                'label_en' => 'Marketing Themes',
                'label_he' => 'מסרים שיווקיים',
                'multi' => true,
                'ai_enabled' => true,
                'tags' => [
                    ['value' => 'spoken_english', 'label_en' => 'Spoken English', 'label_he' => 'אנגלית מדוברת'],
                    ['value' => 'experiential_learning', 'label_en' => 'Experiential Learning', 'label_he' => 'למידה התנסותית'],
                    ['value' => 'community', 'label_en' => 'Community', 'label_he' => 'קהילה'],
                    ['value' => 'social_mobility', 'label_en' => 'Social Mobility', 'label_he' => 'מוביליות חברתית'],
                    ['value' => 'israel_us_connection', 'label_en' => 'Israel–US Connection', 'label_he' => 'חיבור ישראל–ארה״ב', 'synonyms' => ['Israel-US Connection', 'Israel–US Connection']],
                ],
            ],
        ];
    }
}
