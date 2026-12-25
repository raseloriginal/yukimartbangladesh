@props(['user'])
<button type="button" data-open="new-password" data-action="{{ route('new-password', $user->id) }}" data-fill="{{ json_encode(['ask' => t('password.ask', ['name' => $user->name])]) }}" {{ $attributes->class('btn btn-2 btn-small') }}>{{ t('password.new') }}</button>
