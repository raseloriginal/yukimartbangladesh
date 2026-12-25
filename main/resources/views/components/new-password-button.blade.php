@props(['user', 'route' => 'new-password'])
<button type="button" data-open="new-password" data-action="{{ route($route, $user->id) }}" data-fill="{{ json_encode(['ask' => t('password.ask', ['name' => $user->name])]) }}" {{ $attributes->class('btn btn-2 btn-small') }}>{{ t('password.new') }}</button>
