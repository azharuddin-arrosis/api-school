<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LandingSetting;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LandingSettingController extends Controller
{
    use ApiResponse;

    public function show(): JsonResponse
    {
        $setting = LandingSetting::query()->first();

        return $this->successResponse($setting, 'Pengaturan landing page');
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'hero_badge' => ['nullable', 'string', 'max:255'],
            'hero_title' => ['nullable', 'string', 'max:255'],
            'hero_subtitle' => ['nullable', 'string'],
            'hero_cta_text' => ['nullable', 'string', 'max:100'],
            'about_title' => ['nullable', 'string', 'max:255'],
            'about_content' => ['nullable', 'string'],
            'vision' => ['nullable', 'string'],
            'mission_json' => ['nullable', 'array'],
            'mission_json.*' => ['string', 'max:500'],
            'principal_name' => ['nullable', 'string', 'max:255'],
            'principal_title' => ['nullable', 'string', 'max:255'],
            'principal_message' => ['nullable', 'string'],
            'principal_photo_url' => ['nullable', 'string', 'max:255'],
            'show_stats' => ['sometimes', 'boolean'],
            'show_ppdb' => ['sometimes', 'boolean'],
            'show_posts' => ['sometimes', 'boolean'],
            'show_modules' => ['sometimes', 'boolean'],
            'whatsapp_ppdb' => ['nullable', 'string', 'max:50'],
            'instagram_url' => ['nullable', 'string', 'max:255'],
            'youtube_url' => ['nullable', 'string', 'max:255'],
            'facebook_url' => ['nullable', 'string', 'max:255'],
            'service_hours' => ['nullable', 'string', 'max:255'],
        ]);

        $setting = LandingSetting::query()->first();
        if ($setting) {
            $setting->update($data);
        } else {
            $setting = LandingSetting::create($data);
        }

        return $this->successResponse($setting, 'Pengaturan landing page disimpan');
    }
}
