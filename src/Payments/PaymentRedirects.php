<?php

namespace Statamic\FormsPro\Payments;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades\Form;
use Statamic\Facades\URL;
use Statamic\FormsPro\AutomagicForms\AutomagicForms;

use function Statamic\trans as __;

class PaymentRedirects
{
    public function __construct(
        public readonly string $form,
        public readonly string $redirect,
        public readonly string $returnTo,
        public readonly string $context,
    ) {}

    public static function record(Submission $submission): void
    {
        $redirects = static::isAutomagicRequest()
            ? static::forAutomagicForm($submission)
            : static::forFormTag($submission);

        $submission->set('_payment_redirect', $redirects->redirect);
        $submission->set('_payment_return_to', $redirects->returnTo);
        $submission->set('_payment_context', $redirects->context);
    }

    public static function of(Submission $submission): self
    {
        return new self(
            form: $submission->form()->handle(),
            redirect: $submission->get('_payment_redirect'),
            returnTo: $submission->get('_payment_return_to'),
            context: $submission->get('_payment_context'),
        );
    }

    private static function isAutomagicRequest(): bool
    {
        return Str::is('statamic.forms-pro.form.*.store', request()->route()?->getName());
    }

    private static function forAutomagicForm(Submission $submission): self
    {
        $form = $submission->form()->handle();

        return new self(
            form: $form,
            redirect: AutomagicForms::route('success', ['form' => $form]),
            returnTo: AutomagicForms::route('index', ['form' => $form, 'page' => request()->route('page')]),
            context: 'automagic',
        );
    }

    private static function forFormTag(Submission $submission): self
    {
        $redirect = Form::getSubmissionRedirect($submission)
            ?: static::internal(request()->input('_redirect'))
            ?: Uri::of(static::previousUrl())->withoutQuery('page')->__toString();

        return new self(
            form: $submission->form()->handle(),
            redirect: $redirect,
            returnTo: static::internal(request()->input('_error_redirect')) ?: static::previousUrl(),
            context: 'tag',
        );
    }

    private static function internal(?string $url): ?string
    {
        return $url && ! URL::isExternalToApplication($url) ? $url : null;
    }

    private static function previousUrl(): string
    {
        $previous = url()->previous();

        return URL::isExternalToApplication($previous) ? url('/') : $previous;
    }

    public function cache(string $submissionId): void
    {
        Cache::put(static::cacheKey($submissionId), [
            'form' => $this->form,
            'redirect' => $this->redirect,
            'return_to' => $this->returnTo,
            'context' => $this->context,
        ], now()->addDay());
    }

    public static function cached(string $submissionId): ?self
    {
        if (! $data = Cache::get(static::cacheKey($submissionId))) {
            return null;
        }

        return new self(
            form: $data['form'],
            redirect: $data['redirect'],
            returnTo: $data['return_to'],
            context: $data['context'],
        );
    }

    private static function cacheKey(string $submissionId): string
    {
        return "forms-pro.payments.{$submissionId}.redirects";
    }

    public function succeeded(?Submission $submission = null): RedirectResponse
    {
        if ($this->context === 'automagic') {
            session()->flash("form.{$this->form}.submitted", true);
        } elseif (! URL::isExternal($this->redirect)) {
            session()->flash("form.{$this->form}.success", __('Submission successful.'));
            session()->flash("form.{$this->form}.submission_created", true);

            if ($submission) {
                session()->flash('submission', $submission);
            }
        }

        return redirect($this->redirect);
    }

    public function processing(): RedirectResponse
    {
        if ($this->context === 'automagic') {
            session()->flash("form.{$this->form}.submitted", true);
            session()->flash("form.{$this->form}.payment_processing", true);
        } elseif (! URL::isExternal($this->redirect)) {
            session()->flash("form.{$this->form}.success", __('forms-pro::messages.payment_processing'));
            session()->flash("form.{$this->form}.payment_processing", true);
        }

        return redirect($this->redirect);
    }

    public function failed(string $field, string $message): RedirectResponse
    {
        return redirect($this->returnTo)->withErrors([$field => $message], "form.{$this->form}");
    }
}
