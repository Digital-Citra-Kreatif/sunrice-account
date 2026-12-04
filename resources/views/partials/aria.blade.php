{{-- Inside an input's tag: marks it invalid and points to its message while it has one (FormErrors::field). $name, $bag as partials.field-error. --}}
@if (\Sunrice\Account\View\FormErrors::field($errors, $name, $bag ?? 'default') !== null) aria-invalid="true" aria-describedby="{{ \Sunrice\Account\View\FormErrors::id($name) }}" @endif
