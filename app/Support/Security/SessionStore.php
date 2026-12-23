<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Menghapus semua sesi login (driver file & database). */
class SessionStore
{
    public function flush(): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->delete();
        }

        if (config('session.driver') === 'file') {
            // File::files() melewati file tersembunyi, jadi .gitignore tetap ada.
            File::delete(array_map(fn($f) => $f->getPathname(), File::files(config('session.files'))));
        }
    }
}
