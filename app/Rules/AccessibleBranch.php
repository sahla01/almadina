<?php

namespace App\Rules;

use App\Support\BranchAccess;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class AccessibleBranch implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! BranchAccess::allows((int) $value)) {
            $fail('The selected :attribute is outside your assigned branches.');
        }
    }
}
