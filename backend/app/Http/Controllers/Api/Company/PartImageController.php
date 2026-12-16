<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Resources\Company\PartResource;
use App\Models\Part;
use App\Services\Company\Operations\PartImageService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PartImageController extends Controller
{
    public function __construct(private readonly PartImageService $images) {}

    public function show(Request $request, Part $part): StreamedResponse
    {
        return $this->images->show($request, $part);
    }

    public function store(Request $request, Part $part): PartResource
    {
        $request->validate(['image' => ['required', 'file', 'max:2048']], [
            'image.max' => 'Choose an image no larger than 2 MB.',
            'image.uploaded' => 'The image could not be uploaded. Check its size and try again.',
        ]);

        return new PartResource($this->images->replace($request, $part, $request->file('image')));
    }

    public function destroy(Request $request, Part $part): PartResource
    {
        return new PartResource($this->images->remove($request, $part));
    }
}
