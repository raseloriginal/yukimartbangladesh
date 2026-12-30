{{-- Opened by any [data-open="id"]. With an action it holds a form; "add" and "edit" show their own title. --}}
@props(['id', 'title', 'edit' => null, 'action' => null, 'save' => null, 'danger' => false, 'stay' => false])
<dialog id="{{ $id }}" class="dialog" aria-labelledby="{{ $id }}-title" @if ($stay) data-stay @endif>
    <div data-grip class="mb-4 flex items-center justify-between gap-3">
        <div id="{{ $id }}-title" class="text-[22px] font-bold">
            <span @if ($edit) data-only="add" @endif>{{ $title }}</span>
            @if ($edit)<span data-only="edit" hidden>{{ $edit }}</span>@endif
        </div>
        <button type="button" data-close aria-label="{{ t('close_x') }}" class="-mr-2 flex size-12 flex-none items-center justify-center"><x-icon name="close" size="26" width="3" /></button>
    </div>
    @if ($action)
        <form data-ajax method="post" action="{{ $action }}" class="flex flex-col gap-4" novalidate>
            {{ $slot }}
            <x-error />
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" data-close class="btn btn-2">{{ t('close') }}</button>
                <button @class(['btn', 'btn-danger' => $danger])>{{ $save ?? t('save') }}</button>
            </div>
        </form>
    @else
        {{ $slot }}
    @endif
</dialog>
