{{-- The amount of an outside purchase can be corrected until the settlement is confirmed. --}}
<x-dialog id="outside-fix" :title="t('outside.fix')" action="/"><b data-text="what" class="text-[18px]"></b><x-big-money name="paid" :label="t('outside.paid')" /></x-dialog>
