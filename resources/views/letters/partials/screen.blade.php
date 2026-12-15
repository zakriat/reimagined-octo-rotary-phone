{{-- On screen: show the letter as an A4 sheet with a print bar. When printed: A4 with the letterhead on each page. --}}
<style>
    @page { size: A4; margin: 0; }
    @media screen {
        html { background: #e9edf2; }
        body { position: relative; width: 210mm; min-height: 297mm; margin: 64px auto 32px; background: #fff; box-shadow: 0 4px 22px rgba(23, 35, 59, .12); }
        body > .header { position: absolute; }
        body > .footer { position: absolute; }
    }
    .letter-toolbar { position: fixed; top: 0; left: 0; right: 0; z-index: 10; display: flex; justify-content: space-between; align-items: center; padding: 10px 20px; background: #05014a; }
    .letter-toolbar a { color: #fff; text-decoration: none; font: bold 13px Arial, sans-serif; padding: 9px 4px; }
    .letter-toolbar a:hover { text-decoration: underline; }
    .letter-toolbar button { border: 0; border-radius: 7px; padding: 9px 16px; background: #CE524E; color: #fff; font: bold 13px Arial, sans-serif; cursor: pointer; }
    @media print {
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .letter-toolbar { display: none; }
    }
</style>
