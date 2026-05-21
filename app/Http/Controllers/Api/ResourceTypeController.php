<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ResourceType;
use Illuminate\Http\JsonResponse;

class ResourceTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $resources = ResourceType::query()
            ->orderBy('id')
            ->get()
            ->map(fn (ResourceType $resource): array => [
                'id' => $resource->id,
                'code' => $resource->code,
                'name' => $resource->name,
                'unit' => $resource->unit,
                'description' => $resource->description,
            ]);

        return response()->json([
            'resources' => $resources,
        ]);
    }
}
