{{--
    A field's validation message, right under it and tied to its input by id (partials.aria on the
    input). $name: the field; $bag: the form's error bag (default: 'default'). Not an alert of its
    own: focus moves to the first invalid field (partials.focus-invalid), which reads it out.
    Restyle with .account-field__error and the --account-danger and --account-error-icon tokens.
--}}
@php($fieldMessage = \Sunrice\Account\View\FormErrors::field($errors, $name, $bag ?? 'default'))
@if ($fieldMessage !== null)
    <span class="account-field__error" id="{{ \Sunrice\Account\View\FormErrors::id($name) }}">{{ $fieldMessage }}</span>
@endif
