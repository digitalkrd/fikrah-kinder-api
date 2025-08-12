<?php

namespace Database\Seeders;

use App\Enums\FeedbackQuestionTypeEnum;
use App\Models\FeedbackQuestion;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class FeedbackQuestionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $data = [
            [
                'question' => 'لةسةرةتاى دةستثيَكى خويَندن ناوةرؤك و مؤدةلأ بةتةواوي خراونةتة رِوو لةلايةن مامؤستاي بابةت',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'خويَندكار/قوتابي ئاشناكراوة بةسةرضاوةى تر و جؤراو جؤر و ثةيوةست بة مؤدةلةكة جطة لة سةرضاوة سةرةكيةكة',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'سروشتى مؤدةلةكة و شيَوازى ووتنةوةى سةرنجراكيَش و هانى زياترى خويَندكار / قوتابي دةدات شارةزابيت لةم بوارةدا',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'مؤدةلةكة كاريطةرى هةية لةسةر توانا و كارامةيي خويَندكار/قوتابي بؤ بةكارهيَنانى زانستةكةى لة رووى ثراكتيكيةوة',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'لةمؤدةلةكةدا كاتى طونجاو و ثيَويست بؤ ثرسيار و بةشدارى خويَندكار/ قوتابي رةخسيَنراوة',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'ئامرازى ثيَويست بؤ روونكردنةوةى مؤدةلةكة بةكارهيَنرا وةك (سلايد شؤ ، ئؤديؤ ، ظيديؤ ، وايت بؤرد ...هتد)',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'لةم مؤدةلةدا دةرفةت رةخساوة خويَندكار/ قوتابى (سمينار ، راثؤرت ، تويَذينةوة ... هتد) ثيَشكةش بكات',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'مؤدةلةكة لةكاتى دياريكراودا دةست ثيَدةكات و كؤتايي ديَت, كات بةفيرِؤ نادريَت',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'لةكاتى وانة ووتنةوةدا مامؤستا بةهيَمنى و ريَزليَنانةوة هةلَسوكةوتى دةكرد',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'ثرسيارةكانى تاقيكردنةوةكان وكويزةكان رةنطدانةوةى ناوةرؤكى مؤدةلةكة بوون',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'مامؤستاكة كلاس و ثلاتفؤرمي بؤ مؤدةلةكة دروست كردبوو؟ كؤرس مؤدةلأ و سيلةبةس، وتيَبينى وانةكانى لةسةر كلاس و  ثلاتفؤرمي داناوة بةشيَوةيةك كة تؤ ئةتواني بةتةواوي بيخويَنيةوة و دابةزيَنى',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'بةشيَوةيةكى طشتى مامؤستاى مؤدةلةكة سةركةوتوو بوو لةوانةكةيدا',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
            [
                'question' => 'زانياري تةواوم هةية لةسةر ثرِؤسةي بؤلَؤنا وطشت داواكاريةكاني وثيَشتر زؤر بة باشي لةلايةن مامؤستاياني بابةتةكان بةتةواوي بؤمان رِوون كراوةتةوة',
                'type' => FeedbackQuestionTypeEnum::STUDENT->value,
            ],
        ];

        FeedbackQuestion::insert($data);
    }
}
