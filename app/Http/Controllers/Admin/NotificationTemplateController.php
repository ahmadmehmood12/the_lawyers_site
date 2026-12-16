<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppNotificationTemplate;
use App\Models\EmailTemplate;
use App\Models\NotificationDelivery;
use App\Models\WhatsAppTemplate;
use App\Notifications\TemplateTestNotification;
use App\Services\Notifications\NotificationTester;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\HtmlSanitizer;
use App\Support\Notifications\EmailLayout;
use App\Support\Notifications\NotificationPlaceholders;
use App\Support\Notifications\NotificationTemplateRegistry;
use App\Support\Notifications\TemplateText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin, Notifications (settings.manage; docs/Features/Notification-Templates.md): one place for email, WhatsApp,
 * push and in-app templates, the delivery log and test sends. Every template uses named placeholders
 * ({{client.name}}) limited to what its event can fill; previews use sample values and never send anything.
 */
class NotificationTemplateController extends Controller
{
    use Localizable;

    public const Languages = ['en', 'ur'];

    public const Tabs = ['email', 'whatsapp', 'push', 'in_app', 'log', 'test'];

    public function __construct(private WhatsAppClient $whatsApp) {}

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::Tabs, true) ? $request->query('tab') : 'email';
        $filters = $request->only(['search', 'group', 'status', 'language', 'channel', 'event']);

        return Inertia::render('Admin/Notifications', [
            'tab' => $tab,
            'filters' => $filters,
            'templates' => in_array($tab, NotificationTemplateRegistry::Channels, true) ? $this->rows($tab, $request) : null,
            'groups' => collect(NotificationTemplateRegistry::all())->pluck('group')->unique()->values(),
            'events' => in_array($tab, NotificationTemplateRegistry::Channels, true) ? $this->eventOptions($tab) : [],
            'counts' => [
                'email' => EmailTemplate::query()->count(),
                'whatsapp' => WhatsAppTemplate::query()->count(),
                'push' => AppNotificationTemplate::query()->where('channel', 'push')->count(),
                'in_app' => AppNotificationTemplate::query()->where('channel', 'in_app')->count(),
            ],
            'deliveries' => $tab === 'log' ? $this->deliveries($request) : null,
            'totals' => $tab === 'log' ? $this->totals() : [],
            'notificationTest' => $tab === 'test' ? app(NotificationTester::class)->adminPayload($request->user()) : null,
            'whatsapp' => ['configured' => $this->whatsApp->isConfigured(), 'enabled' => $this->whatsApp->isEnabled(), 'provider' => $this->whatsApp->provider()->label(), 'provider_key' => $this->whatsApp->activeKey(), 'display_name' => $this->whatsApp->displayName(), 'settings_url' => route('admin.settings.edit', ['tab' => 'whatsapp'])],
        ]);
    }

    /** New template for an event (key + language from the query), starting from a short draft. */
    public function create(Request $request, string $channel): Response
    {
        $events = NotificationTemplateRegistry::forChannel($channel);
        $key = array_key_exists((string) $request->query('key'), $events) ? (string) $request->query('key') : array_key_first($events);
        $language = in_array($request->query('language'), self::Languages, true) ? $request->query('language') : 'en';

        if ($existing = $this->find($channel, $key, $language)) {
            return $this->edit($request, $channel, $existing->id);
        }

        return $this->editor($channel, $key, $language, null, $request);
    }

    public function edit(Request $request, string $channel, int $template): Response
    {
        $model = $this->query($channel)->findOrFail($template);

        return $this->editor($channel, $model->key, $model->language, $model, $request);
    }

    public function store(Request $request, string $channel): RedirectResponse
    {
        $model = $this->save($request, $channel, null);

        return redirect()->route('admin.notification-templates.edit', [$channel, $model->id])->with('success', $this->savedMessage($model));
    }

    public function update(Request $request, string $channel, int $template): RedirectResponse
    {
        $model = $this->save($request, $channel, $this->query($channel)->findOrFail($template));

        return back()->with('success', $this->savedMessage($model));
    }

    /** Copies a template to another event or language as a draft (WhatsApp: pending, needing approval). */
    public function duplicate(Request $request, string $channel, int $template): RedirectResponse
    {
        $source = $this->query($channel)->findOrFail($template);
        $validated = $request->validate([
            'key' => ['required', Rule::in(array_keys(NotificationTemplateRegistry::forChannel($channel)))],
            'language' => ['required', Rule::in(self::Languages)],
        ]);

        if ($this->find($channel, $validated['key'], $validated['language'])) {
            throw ValidationException::withMessages(['key' => __('A template for this event and language already exists. Edit that one instead.')]);
        }

        $this->assertPlaceholders($validated['key'], $this->texts($channel, $source->toArray()));

        $copy = $source->replicate(['updated_by']);
        $copy->fill(['key' => $validated['key'], 'language' => $validated['language'], 'updated_by' => $request->user()->id]);
        $copy->fill($channel === 'whatsapp' ? ['status' => 'pending', 'name' => $source->name.'_copy'] : ['status' => 'draft']);
        $copy->save();

        activity('admin')->causedBy($request->user())->withProperties(['channel' => $channel, 'from' => $source->id, 'key' => $copy->key, 'language' => $copy->language])->log('notification_template_duplicated');

        return redirect()->route('admin.notification-templates.edit', [$channel, $copy->id])->with('success', __('Copy saved as a draft. Review it, then publish.'));
    }

    /** Publish / unpublish (email, push, in-app) and switch on / off (all channels) from the list. */
    public function status(Request $request, string $channel, int $template): RedirectResponse
    {
        $model = $this->query($channel)->findOrFail($template);
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in($channel === 'whatsapp' ? ['pending', 'approved', 'rejected', 'disabled'] : ['draft', 'published'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $model->fill([...$validated, 'updated_by' => $request->user()->id])->save();
        activity('admin')->causedBy($request->user())->withProperties(['channel' => $channel, 'id' => $model->id, ...$validated])->log('notification_template_status_changed');

        return back()->with('success', $this->savedMessage($model));
    }

    /** Deletes a template; email, push and in-app go back to the built-in wording. */
    public function destroy(Request $request, string $channel, int $template): RedirectResponse
    {
        $model = $this->query($channel)->findOrFail($template);

        if ($model instanceof EmailTemplate && ($path = $model->options['logo_path'] ?? null)) {
            Storage::disk('public')->delete($path);
        }

        $model->delete();
        activity('admin')->causedBy($request->user())->withProperties(['channel' => $channel, 'key' => $model->key, 'language' => $model->language])->log('notification_template_deleted');

        return redirect()->route('admin.notifications.index', ['tab' => $channel])->with('success', $channel === 'whatsapp' ? __('WhatsApp template deleted.') : __('Template deleted. The built-in wording is used again.'));
    }

    /** Live preview with sample values. Renders only; nothing is sent. */
    public function preview(Request $request, string $channel): JsonResponse
    {
        $key = $request->validate(['key' => ['required', Rule::in(array_keys(NotificationTemplateRegistry::forChannel($channel)))]])['key'];
        $language = in_array($request->input('language'), self::Languages, true) ? $request->input('language') : 'en';
        $groups = NotificationTemplateRegistry::find($key)['groups'];
        $samples = NotificationPlaceholders::samples($groups);
        $unknown = array_values(array_diff(TemplateText::keys(implode("\n", $this->texts($channel, $request->all()))), array_keys($samples)));

        $result = $this->withLocale($language, fn () => match ($channel) {
            'email' => $this->emailPreview($request, $key, $language),
            'whatsapp' => $this->whatsAppPreview((string) $request->input('body_preview'), $samples, $request->input('id') ? WhatsAppTemplate::query()->find($request->input('id')) : null),
            default => ['title' => TemplateText::render((string) $request->input('title'), $samples), 'body' => TemplateText::render((string) $request->input('body'), $samples)],
        });

        return response()->json([...$result, 'unknown' => $unknown]);
    }

    /** Sends the drafted template once, with sample values, to the admin (or a typed address / number). */
    public function test(Request $request, string $channel, NotificationTester $tester): RedirectResponse
    {
        $key = $request->validate([
            'key' => ['required', Rule::in(array_keys(NotificationTemplateRegistry::forChannel($channel)))],
            'to' => ['nullable', 'string', 'max:120'],
        ])['key'];
        $admin = $request->user();
        $language = in_array($request->input('language'), self::Languages, true) ? $request->input('language') : 'en';

        if ($channel === 'whatsapp') {
            $samples = NotificationPlaceholders::samples(NotificationTemplateRegistry::find($key)['groups']);
            $draft = new WhatsAppTemplate(['key' => $key, 'name' => (string) $request->input('name', 'test'), 'language' => $language, 'body_preview' => (string) $request->input('body_preview'), 'header_type' => 'none']);
            $map = TemplateText::keys($draft->body_preview);
            $draft->forceFill(['body_preview' => TemplateText::numbered($draft->body_preview, $map), 'variable_count' => count($map)]);
            $result = $tester->whatsApp($admin, $this->whatsApp->activeKey(), (string) ($request->input('to') ?: $admin->phone), $draft, array_map(fn ($v) => $v === '' ? '-' : $v, TemplateText::orderedValues($map, $samples)));

            return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
        }

        if ($channel === 'push' && ! $admin->fcm_token) {
            return back()->with('error', __('Sign in to the mobile app with your admin account on your phone first; the test push goes there.'));
        }

        $notification = new TemplateTestNotification($channel, $key, $channel === 'email' ? $this->draftEmail($request, $key, $language) : null, $channel === 'email' ? null : $this->draftApp($request, $channel, $key, $language));
        $notification->locale($language);

        try {
            if ($channel === 'email' && filled($request->input('to'))) {
                $to = $request->validate(['to' => ['email']])['to'];
                Notification::route('mail', $to)->notifyNow($notification);
            } else {
                $admin->notifyNow($notification);
            }
        } catch (\Throwable $e) {
            return back()->with('error', __('The test could not be sent: :reason', ['reason' => str($e->getMessage())->limit(200)]));
        }

        return back()->with('success', match ($channel) {
            'email' => config('mail.default') === 'log' ? __('Test email written to the log (the mailer is set to log).') : __('Test email sent. Check the inbox.'),
            'push' => __('Test push sent to your phone.'),
            default => __('Test notification added to your bell.'),
        });
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function rows(string $channel, Request $request): LengthAwarePaginator
    {
        $events = NotificationTemplateRegistry::forChannel($channel);
        $saved = $this->query($channel)->with('editor:id,name')->get();
        $rows = collect();

        foreach ($events as $key => $event) {
            foreach (self::Languages as $language) {
                $rows->push($this->row($channel, $key, $language, $event, $saved->first(fn ($t) => $t->key === $key && $t->language === $language)));
            }
        }

        foreach ($saved->reject(fn ($t) => isset($events[$t->key])) as $orphan) {
            $rows->push($this->row($channel, $orphan->key, $orphan->language, null, $orphan));
        }

        $search = mb_strtolower(trim((string) $request->query('search')));
        $rows = $rows
            ->when($search !== '', fn (Collection $c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['label'].' '.$r['key'].' '.($r['template']['name'] ?? '').' '.($r['template']['summary'] ?? '')), $search)))
            ->when($request->query('group'), fn (Collection $c, $g) => $c->where('group', $g))
            ->when($request->query('language'), fn (Collection $c, $l) => $c->where('language', $l))
            ->when($request->query('status'), fn (Collection $c, $s) => $c->filter(fn ($r) => $r['status'] === $s))
            ->values();

        $page = max((int) $request->query('page', 1), 1);

        return new LengthAwarePaginator($rows->forPage($page, 20)->values(), $rows->count(), 20, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }

    /**
     * @param  array<string, mixed>|null  $event
     * @return array<string, mixed>
     */
    private function row(string $channel, string $key, string $language, ?array $event, ?Model $template): array
    {
        $status = match (true) {
            $template === null => $channel === 'whatsapp' ? 'missing' : 'built_in',
            default => $template->status,
        };

        return [
            'id' => $key.'-'.$language,
            'key' => $key,
            'language' => $language,
            'label' => $event['label'] ?? $key,
            'group' => $event['group'] ?? __('Other'),
            'description' => $event['description'] ?? null,
            'status' => $status,
            'template' => $template ? [
                'id' => $template->id,
                'name' => $template->name,
                'summary' => mb_substr(strip_tags((string) match ($channel) {
                    'email' => $template->subject,
                    'whatsapp' => $template->body_preview,
                    default => $template->title.' · '.$template->body,
                }), 0, 140),
                'is_active' => (bool) $template->is_active,
                'updated_at' => $template->updated_at?->toIso8601String(),
                'updated_by' => $template->editor?->name,
                'header_type' => $template->header_type ?? null,
            ] : null,
        ];
    }

    private function editor(string $channel, string $key, string $language, ?Model $model, Request $request): Response
    {
        $event = NotificationTemplateRegistry::find($key) ?? ['label' => $key, 'group' => __('Other'), 'description' => null, 'channels' => [$channel], 'groups' => ['recipient', 'platform']];

        return Inertia::render('Admin/NotificationTemplates/Edit', [
            'channel' => $channel,
            'eventKey' => $key,
            'language' => $language,
            'event' => $event,
            'events' => $this->eventOptions($channel),
            'placeholders' => NotificationPlaceholders::catalog($event['groups']),
            'template' => $model ? $this->editorData($channel, $model) : $this->starter($channel, $key, $language, $event),
            'emailDefaults' => EmailLayout::Defaults,
            'siteLogo' => EmailLayout::shared()['logo'],
            'tester' => ['email' => (string) $request->user()->email, 'phone' => (string) $request->user()->phone, 'has_device' => filled($request->user()->fcm_token), 'mailer' => (string) config('mail.default')],
            'whatsapp' => ['provider' => $this->whatsApp->activeKey(), 'provider_label' => $this->whatsApp->provider()->label()],
        ]);
    }

    /** @return list<array{value: string, label: string, group: string}> */
    private function eventOptions(string $channel): array
    {
        return collect(NotificationTemplateRegistry::forChannel($channel))->map(fn ($e, $k) => ['value' => $k, 'label' => $e['label'], 'group' => $e['group']])->values()->all();
    }

    /** @return array<string, mixed> */
    private function editorData(string $channel, Model $model): array
    {
        $base = ['id' => $model->id, 'name' => $model->name, 'description' => $model->description, 'is_active' => (bool) $model->is_active, 'status' => $model->status, 'updated_at' => $model->updated_at?->toIso8601String(), 'updated_by' => $model->editor?->name];

        return match ($channel) {
            'email' => [...$base, 'subject' => $model->subject, 'preheader' => $model->preheader, 'heading' => $model->heading, 'body' => $model->body ?: self::legacyBody($model), 'options' => EmailLayout::options($model->options)],
            'whatsapp' => [...$base, 'body_preview' => $model->body_preview, 'header_type' => $model->header_type, 'variable_map' => $model->variable_map ?? [], 'meta_body' => $model->metaBody()],
            default => [...$base, 'title' => $model->title, 'body' => $model->body],
        };
    }

    /**
     * A template saved before the builder (intro / outro lines) opens in the editor as paragraphs.
     */
    private static function legacyBody(EmailTemplate $model): string
    {
        $paragraphs = collect(explode("\n", (string) $model->intro))->merge(explode("\n", (string) $model->outro))->map(fn ($l) => trim($l))->filter();

        return $paragraphs->map(fn ($l) => '<p>'.e($l).'</p>')->implode('');
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function starter(string $channel, string $key, string $language, array $event): array
    {
        $dear = $language === 'ur' ? 'محترم' : 'Dear';
        $base = ['id' => null, 'name' => null, 'description' => null, 'is_active' => true, 'status' => $channel === 'whatsapp' ? 'pending' : 'draft', 'updated_at' => null, 'updated_by' => null];

        return match ($channel) {
            'email' => [...$base, 'subject' => $event['label'], 'preheader' => null, 'heading' => $event['label'], 'body' => '<p>'.$dear.' <span class="placeholder">{{recipient.name}}</span>,</p><p></p>', 'options' => EmailLayout::options(null)],
            'whatsapp' => [...$base, 'name' => $key.'_'.($language === 'ur' ? 'ur_' : '').'v1', 'body_preview' => $dear.' {{recipient.name}}, ', 'header_type' => 'none', 'variable_map' => [], 'meta_body' => ''],
            default => [...$base, 'title' => $event['label'], 'body' => ''],
        };
    }

    private function save(Request $request, string $channel, ?Model $model): Model
    {
        $events = array_keys(NotificationTemplateRegistry::forChannel($channel));
        $common = [
            'key' => ['required', Rule::in($events)],
            'language' => ['required', Rule::in(self::Languages)],
            'name' => [$channel === 'whatsapp' ? 'required' : 'nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];

        $validated = $request->validate([...$common, ...match ($channel) {
            'email' => [
                'subject' => ['required', 'string', 'max:160'],
                'preheader' => ['nullable', 'string', 'max:160'],
                'heading' => ['nullable', 'string', 'max:160'],
                'body' => ['required', 'string', 'max:30000'],
                'status' => ['required', Rule::in(['draft', 'published'])],
                'options' => ['array'],
                'options.logo' => ['required', Rule::in(['site', 'name', 'custom', 'none'])],
                'options.header_style' => ['required', Rule::in(['brand', 'light'])],
                'options.header_align' => ['required', Rule::in(['start', 'center'])],
                'options.show_details' => ['boolean'], 'options.show_button' => ['boolean'], 'options.show_signature' => ['boolean'],
                'options.show_contact' => ['boolean'], 'options.show_social' => ['boolean'], 'options.show_reason' => ['boolean'],
                'options.button_label' => ['nullable', 'string', 'max:40'],
                'options.footer_text' => ['nullable', 'string', 'max:500'],
                'logo_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
            ],
            'whatsapp' => [
                'name' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9_]+$/'],
                'body_preview' => ['required', 'string', 'max:1024'],
                'header_type' => ['required', Rule::in(['none', WhatsAppTemplate::HeaderDocument])],
                'status' => ['required', Rule::in(['pending', 'approved', 'rejected', 'disabled'])],
            ],
            default => [
                'title' => ['required', 'string', 'max:160'],
                'body' => ['required', 'string', 'max:500'],
                'status' => ['required', Rule::in(['draft', 'published'])],
            ],
        }], [
            'name.regex' => __('Use the exact Meta template name: lowercase letters, numbers and underscores.'),
        ]);

        $existing = $this->find($channel, $validated['key'], $validated['language']);
        if ($existing && $existing->id !== $model?->id) {
            throw ValidationException::withMessages(['key' => __('A template for this event and language already exists. Edit that one instead.')]);
        }

        $this->assertPlaceholders($validated['key'], $this->texts($channel, $validated));
        $model ??= match ($channel) {
            'email' => new EmailTemplate,
            'whatsapp' => new WhatsAppTemplate(['category' => 'utility']),
            default => new AppNotificationTemplate(['channel' => $channel]),
        };
        $data = collect($validated)->except(['logo_file', 'options'])->all();

        if ($channel === 'email') {
            $options = array_intersect_key(array_merge(EmailLayout::Defaults, $validated['options'] ?? []), EmailLayout::Defaults);
            $options['logo_path'] = $model->options['logo_path'] ?? null;
            if ($request->hasFile('logo_file')) {
                if ($options['logo_path']) {
                    Storage::disk('public')->delete($options['logo_path']);
                }
                $options['logo_path'] = $request->file('logo_file')->store('email-logos', 'public');
            }
            if ($options['logo'] === 'custom' && ! $options['logo_path']) {
                throw ValidationException::withMessages(['logo_file' => __('Upload a logo image, or choose another logo option.')]);
            }
            unset($options['logo_url']);
            $data['options'] = $options;
            $data['body'] = HtmlSanitizer::clean($validated['body']);
            $data['intro'] = null;
            $data['outro'] = null;
        }

        if ($channel === 'whatsapp') {
            $map = TemplateText::variableMap($validated['body_preview'], $model->variable_map);
            $data['variable_map'] = $map;
            $data['variable_count'] = count($map);
        }

        $model->fill([...$data, 'updated_by' => $request->user()->id])->save();
        activity('admin')->causedBy($request->user())->withProperties(['channel' => $channel, 'key' => $model->key, 'language' => $model->language, 'status' => $model->status])->log('notification_template_saved');

        return $model;
    }

    /**
     * Every text field of a template that may hold placeholders.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function texts(string $channel, array $data): array
    {
        $fields = match ($channel) {
            'email' => [$data['subject'] ?? '', $data['preheader'] ?? '', $data['heading'] ?? '', $data['body'] ?? '', $data['options']['footer_text'] ?? ''],
            'whatsapp' => [$data['body_preview'] ?? ''],
            default => [$data['title'] ?? '', $data['body'] ?? ''],
        };

        return array_map(fn ($v) => (string) $v, $fields);
    }

    /**
     * Rejects placeholders the event cannot fill, so a template never sends an empty gap.
     *
     * @param  list<string>  $texts
     */
    private function assertPlaceholders(string $key, array $texts): void
    {
        $allowed = array_keys(NotificationPlaceholders::samples(NotificationTemplateRegistry::find($key)['groups'] ?? []));
        $unknown = array_diff(TemplateText::keys(implode("\n", $texts)), $allowed);

        if ($unknown) {
            throw ValidationException::withMessages(['placeholders' => __('Not available for this event: :list. Use the variables listed beside the editor.', ['list' => collect($unknown)->map(fn ($k) => '{{'.$k.'}}')->implode(', ')])]);
        }
    }

    /** @return array<string, mixed> */
    private function emailPreview(Request $request, string $key, string $language): array
    {
        $draft = $this->draftEmail($request, $key, $language);
        $notification = (new TemplateTestNotification('email', $key, $draft))->locale($language);
        $mail = $notification->toMail($request->user());

        return ['subject' => $mail->subject, 'preheader' => $draft->preheader ? TemplateText::render($draft->preheader, $notification->templateValues($request->user())) : null, 'html' => (string) $mail->render()];
    }

    /**
     * @param  array<string, string>  $samples
     * @return array<string, mixed>
     */
    private function whatsAppPreview(string $body, array $samples, ?WhatsAppTemplate $saved): array
    {
        $map = TemplateText::variableMap($body, $saved?->variable_map);
        $text = TemplateText::render($body, $samples);

        return [
            'text' => $text,
            'length' => mb_strlen($text),
            'meta_body' => TemplateText::numbered($body, $map),
            'variables' => collect($map)->map(fn ($k, $i) => ['position' => $i + 1, 'key' => $k, 'sample' => $samples[$k] ?? ''])->values(),
            'meta_changed' => $saved !== null && $saved->usesNamedPlaceholders() && TemplateText::numbered($body, $map) !== $saved->metaBody(),
        ];
    }

    private function draftEmail(Request $request, string $key, string $language): EmailTemplate
    {
        $saved = $request->input('id') ? EmailTemplate::query()->find($request->input('id')) : null;
        $options = array_intersect_key(array_merge(EmailLayout::Defaults, (array) $request->input('options', [])), EmailLayout::Defaults);
        $options['logo_path'] = $saved?->options['logo_path'] ?? null;

        return new EmailTemplate([
            'key' => $key, 'language' => $language,
            'subject' => (string) $request->input('subject', ''), 'preheader' => $request->input('preheader'), 'heading' => $request->input('heading'),
            'body' => (string) $request->input('body', ''), 'options' => $options,
        ]);
    }

    private function draftApp(Request $request, string $channel, string $key, string $language): AppNotificationTemplate
    {
        return new AppNotificationTemplate(['channel' => $channel, 'key' => $key, 'language' => $language, 'title' => (string) $request->input('title', ''), 'body' => (string) $request->input('body', '')]);
    }

    private function query(string $channel): Builder
    {
        return match ($channel) {
            'email' => EmailTemplate::query(),
            'whatsapp' => WhatsAppTemplate::query(),
            default => AppNotificationTemplate::query()->where('channel', $channel),
        };
    }

    private function find(string $channel, string $key, string $language): ?Model
    {
        return $this->query($channel)->where('key', $key)->where('language', $language)->first();
    }

    private function savedMessage(Model $model): string
    {
        return match (true) {
            $model instanceof WhatsAppTemplate => $model->status === 'approved' || $this->whatsApp->activeKey() === 'green_api'
                ? __('WhatsApp template saved.')
                : __('WhatsApp template saved. Meta sends it once it is approved there and marked approved here.'),
            $model->status === 'published' && $model->is_active => __('Template saved and published. New notifications use it.'),
            default => __('Template saved. It is not used until it is published and switched on.'),
        };
    }

    /** @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, array<string, mixed>> */
    private function deliveries(Request $request): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return NotificationDelivery::query()->where('channel', '!=', 'in_app')
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('channel')->toString(), fn ($q, $c) => $q->where('channel', $c))
            ->when($request->string('event')->trim()->toString(), fn ($q, $e) => $q->where('event', 'like', "%{$e}%"))
            ->latest('id')->paginate(30)->withQueryString()
            ->through(fn ($d) => ['id' => $d->id, 'channel' => $d->channel->value, 'event' => $d->event, 'recipient' => substr($d->recipient, 0, 5).'••••'.substr($d->recipient, -2), 'template' => $d->template, 'status' => $d->status->value, 'attempts' => $d->attempts, 'error' => $d->error, 'created_at' => $d->created_at->toIso8601String()]);
    }

    /** @return Collection<int, array{channel: string, status: string, total: int}> */
    private function totals(): Collection
    {
        return NotificationDelivery::query()->where('channel', '!=', 'in_app')->selectRaw('channel, status, count(*) as total')->groupBy('channel', 'status')->get()
            ->map(fn ($r) => ['channel' => $r->channel instanceof \BackedEnum ? $r->channel->value : $r->channel, 'status' => $r->status instanceof \BackedEnum ? $r->status->value : $r->status, 'total' => (int) $r->total]);
    }
}
