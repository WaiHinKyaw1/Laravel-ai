<?php

namespace App\Services;

use App\Jobs\ProcessVideoJob;
use App\Repositories\VideoJobRepository;
use App\Models\VideoJob;

class VideoAiService
{
    /**
     * Dependency Injection သုံးပြီး Repository ကို ချိတ်ဆက်ခြင်း
     */
    public function __construct(
        protected VideoJobRepository $repository
    ) {}

    /**
     * Video Job အသစ်တစ်ခုကို စတင်ခြင်း (Business Logic)
     */
    public function initiateJob(array $data, int $userId): VideoJob
    {
        // ၁။ လိုအပ်တဲ့ data တွေ ပြင်ဆင်ခြင်း
        $data['user_id'] = $userId; // Auth မရှိရင် default ကို 1 သတ်မှတ်
        $data['status'] = 'pending';

        // ၂။ Repository ကတစ်ဆင့် Database ထဲမှာ သိမ်းခြင်း
        $job = $this->repository->create($data);

        // ၃။ (ရှေ့အဆင့်မှာ လုပ်မယ့်) Background Engine ဆီကို အလုပ်လွှဲပေးခြင်း
       ProcessVideoJob::dispatch($job);

        return $job;
    }

    /**
     * Job ရဲ့ လက်ရှိအခြေအနေကို စစ်ဆေးခြင်း
     */
    public function getJobDetails(int $id): ?VideoJob
    {
        return $this->repository->findWithAssets($id);
    }
}