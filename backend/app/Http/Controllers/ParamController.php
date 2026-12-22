<?php

namespace App\Http\Controllers;

use App\Http\Requests\Param\StoreRequest;
use App\Models\Param;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

class ParamController extends Controller {
    private function paramFor($key): ?Param {
        return $key ? Param::get($key) : null;
    }
    private function multiKeyHistory(string $keys, callable $paramResolver) {
        $keyArray = str_contains($keys, ',')
            ? array_map('trim', explode(',', $keys))
            : [$keys];

        $result = [];

        foreach ($keyArray as $singleKey) {
            $param = $paramResolver($singleKey);
            if ($param) {
                $historyResponse = $param->historyResponse();
                if ($historyResponse instanceof JsonResponse) {
                    $result[] = $historyResponse->getData(true);
                } elseif ($historyResponse instanceof Response) {
                    $result[] = json_decode($historyResponse->getContent(), true);
                } else {
                    $result[] = $historyResponse;
                }
            }
        }
        return response()->json($result);
    }
    public function show($key) {
        return ($this->paramFor($key) ?? abort(404))->append('value');
    }
    public function history($key) {
        return $this->multiKeyHistory($key, fn ($singleKey) => $this->paramFor($singleKey));
    }
    public function store(StoreRequest $request, $key) {
        $this->authorizeWrite($key);
        return $this->saveParam($key, $request->validated('value'));
    }
    public function update($key) {
        $this->authorizeWrite($key);
        $value = request('value');
        if ($value === null) {
            $this->paramFor($key)?->delete();
            return ($this->paramFor($key) ?? abort(404))->append('value');
        }
        return $this->saveParam($key, $value);
    }
    public function destroy($key) {
        $this->authorizeWrite($key);
        ($this->paramFor($key) ?? abort(404))->delete();
        return response()->noContent();
    }
    private function authorizeWrite(string $key): void {
        abort_unless(Param::isWritableBy($key, request()->user()), 403);
    }
    private function saveParam($key, $value) {
        $model        = $this->paramFor($key) ?? abort(404);
        $model->value = $value;
        $model->save();
        return $model;
    }
    private static function authorizeObjectKey(string $key): void {
        abort_unless(Param::isObjectAccessibleBy($key, request()->user()), 403);
    }
    public static function getRoute(string $c, string $middleware) {
        Route::group(['prefix' => '{_}/params', 'middleware' => $middleware], function () use ($c) {
            Route::get('{key}/history', function ($_, $key) use ($c) {
                array_map(fn ($singleKey) => self::authorizeObjectKey(trim($singleKey)), explode(',', $key));
                $controller = new ParamController;
                $model      = $c::findOrFail($_);
                return $controller->multiKeyHistory($key, fn ($singleKey) => $model->param($singleKey, request('fallback', false)));
            });
            Route::get('/{key}', function ($_, $key) use ($c) {
                self::authorizeObjectKey($key);
                return $c::findOrFail($_)->param($key, request('fallback', false));
            })->where('key', '[^,]+');
            Route::post('{key}', function ($_, $key) use ($c) {
                self::authorizeObjectKey($key);
                $model = $c::findOrFail($_);
                $param = $model->param($key, false);
                if ($param) {
                    $param->value = request('value');
                    $param->save();
                }
                return $model->param($key, true)->append('value')->append('fallback');
            })->where('key', '[^,]+');
            Route::put('{key}', function ($_, $key) use ($c) {
                self::authorizeObjectKey($key);
                $model = $c::findOrFail($_);
                $value = request('value');
                $param = $model->param($key, false);

                if ($value === null) {
                    $param?->delete();
                } elseif ($param) {
                    $param->value = $value;
                    $param->save();
                }
                return $model->param($key, true)->append('value')->append('fallback');
            })->where('key', '[^,]+');
            Route::delete('{key}', function ($_, $key) use ($c) {
                self::authorizeObjectKey($key);
                return response()->json($c::findOrFail($_)->param($key, request('fallback', false))->delete());
            })->where('key', '[^,]+');
        });
    }
}
