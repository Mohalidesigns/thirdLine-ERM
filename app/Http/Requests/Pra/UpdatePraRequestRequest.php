<?php

namespace App\Http\Requests\Pra;

use App\Models\Pra\PraRequest;

class UpdatePraRequestRequest extends StorePraRequestRequest
{
    public function authorize(): bool
    {
        /** @var PraRequest|null $praRequest */
        $praRequest = $this->route('praRequest');

        return $praRequest !== null && ($this->user()?->can('update', $praRequest) ?? false);
    }
}
