@once
<style>
    .wa-card { background: #fff; border: 1px solid rgb(var(--gray-200)); border-radius: 18px; overflow: hidden; box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 8px 24px -12px rgba(16, 24, 40, .10); }
    .wa-head { display: flex; align-items: center; gap: 14px; padding: 16px 22px; border-bottom: 1px solid rgb(var(--gray-100)); background: linear-gradient(180deg, rgb(var(--primary-50)) 0%, #fff 100%); }
    .wa-avatar { width: 46px; height: 46px; flex: none; border-radius: 999px; display: grid; place-items: center; font-weight: 700; font-size: 18px; color: #fff; background: linear-gradient(135deg, rgb(var(--primary-500)), rgb(var(--primary-700))); box-shadow: 0 4px 10px -4px rgb(var(--primary-600)); }
    .wa-who { min-width: 0; flex: 1; }
    .wa-name { font-weight: 700; font-size: 16px; color: rgb(var(--gray-900)); }
    .wa-phone { font-size: 13px; color: rgb(var(--gray-500)); direction: ltr; text-align: start; unicode-bidi: plaintext; }
    .wa-when { font-size: 12.5px; color: rgb(var(--gray-500)); white-space: nowrap; background: rgb(var(--gray-100)); padding: 6px 12px; border-radius: 999px; }

    .wa-chat { padding: 26px 22px 30px; background-color: #efeae2; background-image: radial-gradient(rgba(0, 0, 0, .045) 1.2px, transparent 1.2px); background-size: 20px 20px; }
    .wa-bubble { position: relative; max-width: min(460px, 92%); background: #fff; border-radius: 14px; border-start-start-radius: 4px; padding: 8px 8px 6px; box-shadow: 0 1px 1.5px rgba(11, 20, 26, .18); }
    .wa-img-btn { display: block; width: 100%; padding: 0; border: 0; background: none; cursor: zoom-in; border-radius: 10px; overflow: hidden; position: relative; }
    .wa-img { display: block; width: 100%; max-height: 420px; object-fit: cover; border-radius: 10px; transition: transform .25s ease; }
    .wa-img-btn:hover .wa-img { transform: scale(1.02); }
    .wa-zoom-hint { position: absolute; inset-inline-end: 8px; top: 8px; background: rgba(0, 0, 0, .55); color: #fff; font-size: 11px; padding: 3px 9px; border-radius: 999px; opacity: 0; transition: opacity .2s; }
    .wa-img-btn:hover .wa-zoom-hint { opacity: 1; }
    .wa-missing { display: grid; place-items: center; gap: 6px; min-height: 130px; border-radius: 10px; background: rgb(var(--gray-100)); color: rgb(var(--gray-500)); font-size: 13px; text-align: center; padding: 14px; }
    .wa-audio { display: flex; align-items: center; gap: 10px; padding: 6px 4px 2px; }
    .wa-audio-ico { width: 40px; height: 40px; flex: none; border-radius: 999px; display: grid; place-items: center; color: #fff; background: rgb(var(--primary-500)); }
    .wa-audio audio { flex: 1; min-width: 0; height: 38px; }
    .wa-text { margin: 8px 6px 2px; font-size: 15.5px; line-height: 1.75; color: rgb(var(--gray-900)); white-space: pre-wrap; word-break: break-word; }
    .wa-foot { display: flex; align-items: center; justify-content: flex-end; gap: 5px; margin: 2px 6px 0; font-size: 11.5px; color: rgb(var(--gray-500)); }
    .wa-tick { color: #53bdeb; }

    .wa-lightbox { position: fixed; inset: 0; z-index: 60; display: grid; place-items: center; background: rgba(15, 23, 42, .82); padding: 24px; cursor: zoom-out; backdrop-filter: blur(3px); }
    .wa-lightbox img { max-width: min(1100px, 94vw); max-height: 90vh; border-radius: 12px; box-shadow: 0 30px 80px rgba(0, 0, 0, .5); }

    .wa-panel { margin: 0 22px 22px; padding: 16px 18px; border-radius: 14px; background: rgb(var(--gray-50)); border: 1px solid rgb(var(--gray-200)); border-inline-start: 4px solid rgb(var(--primary-500)); }
    .wa-panel:first-of-type { margin-top: 22px; }
    .wa-panel-label { display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 700; letter-spacing: .02em; color: rgb(var(--primary-700)); margin-bottom: 8px; }
    .wa-panel-text { font-size: 15.5px; line-height: 1.85; color: rgb(var(--gray-800)); white-space: pre-wrap; word-break: break-word; }
    .wa-panel.is-pending { background: rgb(var(--warning-50)); border-color: rgb(var(--warning-200)); border-inline-start-color: rgb(var(--warning-500)); }
    .wa-panel.is-pending .wa-panel-label { color: rgb(var(--warning-700)); }
    .wa-panel.is-pending .wa-panel-text { color: rgb(var(--warning-800)); font-size: 14px; }

    .wa-side { background: #fff; border: 1px solid rgb(var(--gray-200)); border-radius: 18px; overflow: hidden; box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 8px 24px -12px rgba(16, 24, 40, .10); }
    .wa-side-hero { padding: 20px 20px 16px; background: linear-gradient(180deg, rgb(var(--gray-50)), #fff); border-bottom: 1px solid rgb(var(--gray-100)); }
    .wa-eyebrow { font-size: 11.5px; font-weight: 600; color: rgb(var(--gray-500)); margin-bottom: 8px; }
    .wa-status { display: inline-flex; align-items: center; gap: 8px; padding: 7px 14px; border-radius: 999px; font-weight: 700; font-size: 14px; }
    .wa-dot { width: 9px; height: 9px; border-radius: 999px; background: currentColor; box-shadow: 0 0 0 4px color-mix(in srgb, currentColor 18%, transparent); }
    .wa-status.c-gray { color: rgb(var(--gray-700)); background: rgb(var(--gray-100)); }
    .wa-status.c-info { color: rgb(var(--info-700)); background: rgb(var(--info-50)); }
    .wa-status.c-warning { color: rgb(var(--warning-700)); background: rgb(var(--warning-50)); }
    .wa-status.c-success { color: rgb(var(--success-700)); background: rgb(var(--success-50)); }
    .wa-status.c-danger { color: rgb(var(--danger-700)); background: rgb(var(--danger-50)); }
    .wa-rows { padding: 6px 20px 8px; }
    .wa-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 0; border-bottom: 1px dashed rgb(var(--gray-200)); font-size: 14px; }
    .wa-row:last-child { border-bottom: 0; }
    .wa-row dt { color: rgb(var(--gray-500)); display: flex; align-items: center; gap: 7px; }
    .wa-row dd { margin: 0; font-weight: 600; color: rgb(var(--gray-900)); text-align: end; min-width: 0; overflow-wrap: anywhere; }
    .wa-chip { display: inline-block; padding: 3px 11px; border-radius: 999px; font-size: 12.5px; font-weight: 600; background: rgb(var(--info-50)); color: rgb(var(--info-700)); }
    .wa-chip.gray { background: rgb(var(--gray-100)); color: rgb(var(--gray-700)); }
    .wa-conf { padding: 4px 20px 18px; }
    .wa-conf-top { display: flex; justify-content: space-between; align-items: baseline; font-size: 13px; color: rgb(var(--gray-500)); margin-bottom: 8px; }
    .wa-conf-top b { font-size: 22px; color: rgb(var(--gray-900)); }
    .wa-bar { height: 9px; border-radius: 999px; background: rgb(var(--gray-100)); overflow: hidden; }
    .wa-bar > span { display: block; height: 100%; border-radius: 999px; }
    .wa-section-title { padding: 16px 20px 4px; font-size: 12px; font-weight: 700; color: rgb(var(--gray-500)); }
    .wa-timeline { list-style: none; margin: 0; padding: 8px 20px 20px; position: relative; }
    .wa-timeline li { position: relative; padding-inline-start: 26px; padding-bottom: 16px; font-size: 13.5px; }
    .wa-timeline li:last-child { padding-bottom: 0; }
    .wa-timeline li::before { content: ''; position: absolute; inset-inline-start: 5px; top: 18px; bottom: -2px; width: 2px; background: rgb(var(--gray-200)); }
    .wa-timeline li:last-child::before { display: none; }
    .wa-timeline li::after { content: ''; position: absolute; inset-inline-start: 0; top: 4px; width: 12px; height: 12px; border-radius: 999px; background: rgb(var(--primary-500)); box-shadow: 0 0 0 4px rgb(var(--primary-100)); }
    .wa-timeline li.pending::after { background: rgb(var(--gray-300)); box-shadow: 0 0 0 4px rgb(var(--gray-100)); }
    .wa-tl-title { font-weight: 600; color: rgb(var(--gray-900)); }
    .wa-tl-sub { color: rgb(var(--gray-500)); font-size: 12.5px; margin-top: 1px; }
    .wa-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11px; direction: ltr; unicode-bidi: plaintext; color: rgb(var(--gray-500)); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: block; max-width: 100%; }

    .wa-fields { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; padding: 18px 22px 22px; }
    .wa-field { padding: 12px 14px; border-radius: 12px; background: rgb(var(--gray-50)); border: 1px solid rgb(var(--gray-200)); }
    .wa-field small { display: block; font-size: 11.5px; color: rgb(var(--gray-500)); margin-bottom: 3px; }
    .wa-field span { font-weight: 600; color: rgb(var(--gray-900)); overflow-wrap: anywhere; }
    .wa-card-title { display: flex; align-items: center; gap: 8px; padding: 16px 22px 0; font-weight: 700; color: rgb(var(--gray-900)); }
</style>
@endonce
