<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InstitutionProfile;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class InstitutionController extends Controller
{
    use ApiResponse;

    public function show(): JsonResponse
    {
        $profile = InstitutionProfile::query()->first();

        return $this->successResponse($profile, 'Profil instansi');
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'npsn' => ['nullable', 'string', 'max:30'],
            'npy' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'logo_url' => ['nullable', 'string', 'max:255'],
            'letterhead_json' => ['nullable', 'array'],
            'letterhead_json.lines' => ['nullable', 'array', 'max:4'],
            'letterhead_json.lines.*' => ['string', 'max:255'],
        ]);

        $profile = InstitutionProfile::query()->first();
        if ($profile) {
            $profile->update($data);
        } else {
            $profile = InstitutionProfile::create($data);
        }

        return $this->successResponse($profile, 'Profil instansi disimpan');
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
        ], [
            'logo.required' => 'File logo wajib dipilih.',
            'logo.mimes' => 'Format logo harus PNG atau JPG.',
            'logo.max' => 'Ukuran logo maksimal 2MB.',
        ]);

        if ($validator->fails()) {
            return $this->errorResponse(
                $validator->errors()->first(),
                'VALIDATION_ERROR',
                $validator->errors()->toArray(),
                400
            );
        }

        $profile = InstitutionProfile::query()->first()
            ?? InstitutionProfile::create(['name' => 'Apps School']);

        $this->deleteManagedLogo($profile);

        $path = $request->file('logo')->store('institution', 'public');
        $profile->update(['logo_url' => Storage::disk('public')->url($path)]);

        return $this->successResponse($profile, 'Logo berhasil diunggah');
    }

    public function deleteLogo(): JsonResponse
    {
        $profile = InstitutionProfile::query()->first();

        if ($profile) {
            $this->deleteManagedLogo($profile);
            $profile->update(['logo_url' => null]);
        }

        return $this->successResponse($profile, 'Logo berhasil dihapus');
    }

    private function deleteManagedLogo(InstitutionProfile $profile): void
    {
        if ($profile->logo_url && Str::contains($profile->logo_url, '/storage/institution/')) {
            Storage::disk('public')->delete(Str::after($profile->logo_url, '/storage/'));
        }
    }
}
