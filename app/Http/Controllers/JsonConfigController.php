<?php

namespace App\Http\Controllers;

use App\Models\Configuration;
use App\Models\HardwareModel;

class JsonConfigController extends Controller
{
    public function show(Configuration $config, string $model)
    {
        $hardwareModel = HardwareModel::whereJsonContains('model_identifier', $model)->first();

        if (is_null($hardwareModel)) {
            abort(404);
        }

        $nudgeConfig = $config->resolveNudgeConfig($hardwareModel);

        return response()->json(
            data: $nudgeConfig,
            headers: ['Content-Type' => 'application/json;charset=UTF-8', 'Charset' => 'utf-8'],
            options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
    }
}
