<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\LegalPages;
use Illuminate\View\View;

/**
 * Public Terms of Use and Privacy Policy, open to guests and to signed-in users whether
 * or not their email is verified. In production they answer 404 until the operator's
 * details are configured (config/legal.php).
 */
class LegalController extends Controller
{
    public function terms(): View
    {
        return $this->page('legal.terms');
    }

    public function privacy(): View
    {
        return $this->page('legal.privacy');
    }

    private function page(string $view): View
    {
        abort_unless(LegalPages::available(), 404);

        return view($view, [
            'legal' => LegalPages::details(),
            'missing' => LegalPages::missing(),
        ]);
    }
}
