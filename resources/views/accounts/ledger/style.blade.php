{{--
    The Nepal Connect look for the ledger pages (chart of accounts, an
    account's ledger, trial balance) and a voucher's own page: the same
    pos.css / bills.css as the other pages, plus a plain ledger table.
    Each page sets its own $t(ne, en) for the labels.
--}}
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.nclg .pos-intro .top-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.nclg .top-actions a,.nclg .top-actions button{display:inline-flex;align-items:center;min-height:40px;padding:6px 14px;border:1px solid #e3cfd7;border-radius:9px;background:#fff;color:#741128;text-decoration:none;font-weight:600}
.nclg .top-actions .primary{background:#741128;color:#fff;border-color:#741128}
.nclg h2.sec{color:#741128;font-size:18px;margin:0 0 10px}
.nclg .scroll{overflow:auto}
.nclg table.led{width:100%;border-collapse:collapse;font-size:14px}
.nclg table.led th,.nclg table.led td{border-bottom:1px solid #eadde3;padding:7px 9px;text-align:left;vertical-align:top}
.nclg table.led thead th{background:#fbf5f7;color:#581e2b;font-weight:700;white-space:nowrap}
.nclg table.led .n{text-align:right;white-space:nowrap}
.nclg table.led tr.group th{background:#f7eff2;color:#741128}
.nclg table.led tfoot td{font-weight:700;border-top:2px solid #d9c2cb}
.nclg table.led a{color:#741128}
.nclg .pill{display:inline-block;font-size:12px;padding:1px 7px;border-radius:8px;background:#f1ecee;color:#6b5a62;margin-left:6px}.nclg .pill.red{background:#fff0f1;color:#962938}
.nclg .muted{color:#8a7981}
.nclg .notice{background:#f7eff2;border-radius:9px;padding:9px 13px;font-size:14px;color:#581e2b}
.nclg .filters{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin:0 0 12px}
.nclg .filters .row{flex:1 1 auto;margin:0}
.nclg .rowbtn{border:1px solid #e8d6de;border-radius:6px;background:#fff8fb;color:#78283f;padding:3px 9px;font-size:13px}
.nclg-dlg{width:min(96vw,560px)}
.nclg-dlg h2{color:#741128}.nclg-dlg label{display:block;font-weight:600;margin:8px 0 4px}.nclg-dlg input,.nclg-dlg select{width:100%}
.nclg dl.info{display:grid;grid-template-columns:30% 1fr;gap:4px 12px}.nclg dl.info dt{color:#741128;font-weight:600}.nclg dl.info dd{margin:0}
.nclg .signs{display:flex;justify-content:space-between;gap:14px;margin-top:50px;font-size:13px}.nclg .signs span{flex:1;border-top:1px solid #999;text-align:center;padding-top:4px}
@media print{.nclg .top-actions,.nclg .filters,#sidebar,.nc-topbar,header{display:none!important}.nclg .bcard{border:0;padding:0}}
@media(max-width:700px){.nclg .pos-intro{flex-direction:column}.nclg dl.info{grid-template-columns:1fr}}
</style>
