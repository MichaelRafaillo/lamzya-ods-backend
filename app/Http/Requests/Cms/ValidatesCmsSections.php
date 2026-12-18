<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Services\CMS\CmsSectionSchema;
use Illuminate\Validation\Validator;

trait ValidatesCmsSections
{
    protected function validateCmsSections(Validator $validator): void
    {
        CmsSectionSchema::validateBlocks($validator, 'blocks');
    }

    /**
     * @return array<string, mixed>
     */
    public function cmsPagePayload(): array
    {
        $data = $this->validated();

        if (array_key_exists('blocks', $data)) {
            $data['blocks'] = CmsSectionSchema::normalize($data['blocks']);
        }

        return $data;
    }
}
