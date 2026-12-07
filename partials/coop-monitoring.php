<?php require_once __DIR__.'/report-modal-buttons.php'; ?>
<dialog id="coop-monitoring" class="fixed inset-0 m-auto max-h-[92dvh] w-[min(980px,94vw)] overflow-hidden rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-black/60 dark:border-gs-border dark:bg-gs-surface dark:text-gs-text" aria-labelledby="coop-monitoring-title" aria-describedby="coop-monitoring-period">
 <section class="flex max-h-[90dvh] flex-col">
  <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 px-4 py-4 sm:px-5 dark:border-gs-border">
   <div class="flex min-w-0 items-center gap-3">
    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-800 [&_svg]:size-5 dark:bg-[var(--gs-header)] dark:text-gs-text"><?=ui_icon('bolt')?></span>
    <div>
     <h2 id="coop-monitoring-title" class="m-0 text-lg font-semibold">COOP Consumption</h2>
     <p class="my-1 flex items-center gap-1.5 text-sm text-slate-600 [&_svg]:size-4 dark:text-[var(--gs-text-secondary)]"><?=ui_icon('calendar')?><span id="coop-monitoring-period"></span></p>
    </div>
   </div>
   <form method="dialog" class="m-0"><button type="submit" class="<?=REPORT_MODAL_ICON_BUTTON?>" aria-label="Close COOP Consumption"><?=ui_icon('close')?></button></form>
  </div>
  <div class="flex min-h-0 flex-col gap-3 overflow-auto px-4 py-4 sm:px-5">
   <dl class="coop-monitoring-metrics m-0 grid grid-cols-3 gap-2">
    <?php foreach([
     ['users','Registered Accounts','registered'],['file-check','With Billing','billed'],['file-minus','No Billing','missing'],
    ] as [$icon,$label,$key]): ?>
     <div class="flex min-w-0 flex-col justify-between gap-1 rounded-lg border border-slate-200 bg-slate-50 p-2 sm:p-3 dark:border-gs-border dark:bg-[var(--gs-surface-alt)]">
      <dt class="flex items-start gap-1.5 text-xs text-slate-600 [&_svg]:size-4 [&_svg]:shrink-0 dark:text-[var(--gs-text-secondary)]"><?=ui_icon($icon)?><?=bh($label)?></dt>
      <dd id="coop-monitoring-<?=bh($key)?>" class="m-0 text-lg font-semibold tabular-nums">—</dd>
     </div>
    <?php endforeach; ?>
   </dl>
   <div class="flex flex-col gap-2 sm:flex-row">
    <div class="relative min-w-0 flex-1">
     <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-500 [&_svg]:size-4 dark:text-[var(--gs-text-muted)]"><?=ui_icon('zoom')?></span>
     <input id="coop-monitoring-search" type="search" class="box-border h-9 w-full rounded-md border border-slate-300 bg-transparent pr-10 pl-9 text-sm text-slate-900 focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:outline-none! dark:border-gs-border dark:bg-gs-surface dark:text-gs-text" aria-label="Search accounts" placeholder="Search account or area..." autofocus>
     <button id="coop-monitoring-clear" type="button" class="<?=REPORT_MODAL_ICON_BUTTON?> absolute inset-y-0 right-0" aria-label="Clear account search" hidden><?=ui_icon('close')?></button>
    </div>
    <select id="coop-monitoring-area" class="h-9 w-full min-w-0 rounded-md border border-slate-300 bg-transparent px-2 text-sm focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:outline-none! sm:w-56 dark:border-gs-border dark:bg-gs-surface" aria-label="Filter by GENSTAT area"><option value="">All Areas</option></select>
   </div>
   <p id="coop-monitoring-status" class="m-0 text-sm text-slate-600 empty:hidden dark:text-[var(--gs-text-secondary)]" role="status"></p>
   <div class="overflow-hidden rounded-lg border border-slate-200 dark:border-gs-border">
    <div class="coop-monitoring-table max-h-[47dvh] min-h-12 overflow-auto" tabindex="0" role="region" aria-label="COOP account consumption">
     <table class="w-full! min-w-[540px] table-fixed border-separate border-spacing-0 bg-white! font-sans! text-sm! dark:bg-gs-surface!">
      <colgroup><col class="w-1/5"><col class="w-[41%]"><col class="w-[24%]"><col class="w-[15%]"></colgroup>
      <thead class="text-slate-600 dark:text-[var(--gs-text-secondary)] [&_th]:bg-slate-50! dark:[&_th]:bg-[var(--gs-header)]!"><tr><th scope="col">Account Code</th><th scope="col">Account Name</th><th scope="col">GenStat Area</th><th scope="col">KWH</th></tr></thead>
      <tbody id="coop-monitoring-rows" class="[&_tr:hover_td]:bg-slate-50! dark:[&_tr:hover_td]:bg-[var(--gs-hover)]!"></tbody>
     </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-3 py-2 text-sm dark:border-gs-border dark:bg-[var(--gs-surface-alt)]" aria-live="polite" hidden>
     <div><span>Filtered subtotal</span><p id="coop-monitoring-count" class="m-0 text-xs text-slate-600 dark:text-[var(--gs-text-secondary)]"></p></div><strong id="coop-monitoring-subtotal" class="ml-auto text-right tabular-nums"></strong>
    </div>
   </div>
  </div>
  <div class="coop-monitoring-footer flex shrink-0 items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 sm:px-5 dark:border-gs-border">
   <p class="m-0 flex items-center gap-2 text-xs text-slate-600 [&_svg]:size-4 [&_svg]:shrink-0 dark:text-[var(--gs-text-secondary)]"><?=ui_icon('info')?> Accounts without billing records contribute 0.00 KWH to the report.</p>
   <form method="dialog" class="m-0 shrink-0"><button type="submit" class="<?=REPORT_MODAL_SECONDARY_BUTTON?>">Close</button></form>
  </div>
 </section>
</dialog>
