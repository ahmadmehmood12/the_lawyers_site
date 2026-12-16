<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Notifications\PlatformNotification;
use App\Services\Branding\BrandPalette;
use App\Support\Notifications\EmailLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Admin, Settings, Branding, Brand colours (settings.manage; docs/Features/Branding.md).
 * The admin picks a preset and optionally a custom primary and accent colour, previews the generated
 * palette on sample UI and on a real email, then publishes. Nothing changes for users until published.
 */
class BrandColorController extends Controller
{
    /** @return array<string, mixed> Props for the Settings page. */
    public static function payload(): array
    {
        return [
            'current' => BrandPalette::current()->toArray(),
            'presets' => collect(BrandPalette::Presets)->map(fn (array $p, string $key) => ['value' => $key, 'label' => __($p['label']), 'primary' => $p['primary'], 'accent' => $p['accent'], 'paper' => $p['ivory']])->values(),
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $palette = $this->paletteFrom($request);
        $preset = BrandPalette::Presets[$palette->preset];

        Setting::put('site_theme', $palette->preset);
        Setting::put('brand_primary', $palette->primary === $preset['primary'] ? null : $palette->primary);
        Setting::put('brand_accent', $palette->accent === $preset['accent'] ? null : $palette->accent);

        activity('admin')->causedBy($request->user())->withProperties(['preset' => $palette->preset, 'primary' => $palette->primary, 'accent' => $palette->accent])->log('brand_colors_published');

        return back()->with('success', __('Brand colours published. The website, emails, PDFs and the mobile app now use them.'));
    }

    /** The generated palette for a draft choice (nothing is saved). */
    public function preview(Request $request): JsonResponse
    {
        $palette = $this->paletteFrom($request);

        return response()->json(['palette' => $palette->toArray(), 'css' => $palette->cssVariables(), 'email' => $palette->email()]);
    }

    /** A sample notification email in the draft colours, for the preview frame. */
    public function emailPreview(Request $request): Response
    {
        $palette = $this->paletteFrom($request);
        $site = PlatformNotification::siteName();

        return response()->view('mail.notification', [
            ...EmailLayout::shared(),
            'brand' => $palette->email(),
            'site' => $site,
            'rtl' => app()->getLocale() === 'ur',
            'layout' => EmailLayout::options(null),
            'preheader' => null,
            'body_html' => null,
            'heading' => __('Hearing tomorrow: :case', ['case' => 'Sana Malik vs. Kamran Javed']),
            'greeting' => __('Dear :name,', ['name' => 'Sana Malik']),
            'intro' => [__('This is how notification emails will look in the new colours.')],
            'details' => [__('Case') => 'Sana Malik vs. Kamran Javed', __('Court') => 'Family Courts Lahore', __('Date and time') => now()->addDay()->translatedFormat('l, d F Y').', 10:00 AM'],
            'code' => null,
            'action_label' => __('Open case'),
            'action_url' => url('/'),
            'notice' => __('Please reach the court 30 minutes early with your CNIC.'),
            'outro' => [],
        ]);
    }

    private function paletteFrom(Request $request): BrandPalette
    {
        $validated = $request->validate([
            'preset' => ['required', Rule::in(array_keys(BrandPalette::Presets))],
            'primary' => ['nullable', 'regex:/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'accent' => ['nullable', 'regex:/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
        ]);

        return BrandPalette::make($validated['preset'], $validated['primary'] ?? null, $validated['accent'] ?? null);
    }
}
