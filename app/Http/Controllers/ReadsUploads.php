<?php

namespace App\Http\Controllers;

use App\Support\Table\Table;
use App\Support\Table\TableReader;
use App\Support\Table\Template;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * For pages where people upload a template that they filled in.
 */
trait ReadsUploads
{
    /**
     * @param  array<string, array<int, mixed>>  $rules  For the other fields of the form
     *
     * @throws ValidationException
     */
    private function uploaded(Request $request, Template $template, array $rules = []): Table
    {
        $request->validate(
            [...$rules, 'file' => ['bail', 'required', 'file', 'extensions:xlsx,csv', 'max:5120']],
            [
                'file.extensions' => __('import.wrong_type'),
                'file.max' => __('import.too_big'),
                // PHP has its own limit, which can be lower on some servers.
                'file.uploaded' => __('import.not_uploaded'),
            ],
        );
        $file = $request->file('file');

        return new TableReader()->read($template, $file->getPathname(), $file->getClientOriginalName());
    }
}
