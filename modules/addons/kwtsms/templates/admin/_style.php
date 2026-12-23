<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Lato:wght@400;700&family=Montserrat:wght@600;700&family=Cairo:wght@400;700&display=swap" rel="stylesheet">
<style>
/* every colour is a --kwt-* token; light values equal the old literals. WHMCS (Blend, Iris, Twenty-One, Nexus) has no dark mode of its own, so there is deliberately no dark block here */
:root{--kwt-primary:#FFA200;--kwt-primary-hover:#e69100;--kwt-primary-deep:#e08000;--kwt-primary-disabled:#ffd580;--kwt-primary-wash:#fff3e0;--kwt-primary-wash-line:#ffe0b2;
--kwt-info-bg:#fff8e1;--kwt-info-text:#7a5c00;--kwt-ok:#27ae60;--kwt-ok-bg:#d4edda;--kwt-ok-text:#155724;
--kwt-danger:#e74c3c;--kwt-danger-hover:#c0392b;--kwt-danger-bg:#f8d7da;--kwt-danger-text:#721c24;--kwt-warn:#f39c12;--kwt-accent:#79CCF2;
--kwt-text:#434345;--kwt-text-2:#666;--kwt-text-muted:#888;--kwt-text-faint:#aaa;
--kwt-surface:#fff;--kwt-surface-alt:#f5f5f5;--kwt-surface-head:#f8f8f8;--kwt-hover:#fafafa;--kwt-knob:#fff;--kwt-on-fill:#fff;
--kwt-line:#e8e8e8;--kwt-line-2:#eee;--kwt-line-soft:#f0f0f0;--kwt-line-strong:#ddd;--kwt-switch-off:#ccc;
--kwt-ring:rgba(255,162,0,.12);--kwt-shadow-1:rgba(0,0,0,.05);--kwt-shadow-2:rgba(0,0,0,.04)}
.kwt-wrap{font-family:'Lato',sans-serif;color:var(--kwt-text);padding:0 0 40px}
.kwt-tabbar{display:flex;flex-wrap:wrap;border-bottom:3px solid var(--kwt-primary);margin-bottom:24px}
.kwt-tabbar a{display:inline-block;padding:9px 18px;font-family:'Montserrat',sans-serif;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:var(--kwt-text);text-decoration:none;border-radius:4px 4px 0 0;transition:background .15s,color .15s}
.kwt-tabbar a:hover{background:var(--kwt-primary-wash);color:var(--kwt-primary);text-decoration:none}
.kwt-tabbar a.active{background:var(--kwt-primary);color:var(--kwt-on-fill)}
.kwt-card{background:var(--kwt-surface);border:1px solid var(--kwt-line);border-radius:4px;padding:24px;margin-bottom:20px;box-shadow:0 1px 3px var(--kwt-shadow-1)}
.kwt-card-title{font-family:'Montserrat',sans-serif;font-weight:700;font-size:12px;text-transform:uppercase;letter-spacing:.5px;color:var(--kwt-primary);margin:0 0 18px;padding-bottom:10px;border-bottom:1px solid var(--kwt-line-soft)}
.kwt-stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:20px}
.kwt-stat{background:var(--kwt-surface);border:1px solid var(--kwt-line);border-radius:4px;padding:18px 20px;text-align:center;box-shadow:0 1px 3px var(--kwt-shadow-2)}
.kwt-stat-label{font-size:10px;text-transform:uppercase;letter-spacing:.7px;color:var(--kwt-text-muted);margin-bottom:8px;font-family:'Montserrat',sans-serif;font-weight:700}
.kwt-stat-value{font-size:20px;font-weight:700;color:var(--kwt-text);line-height:1.2}
.kwt-badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.3px}
.kwt-badge-on{background:var(--kwt-ok);color:var(--kwt-on-fill)}
.kwt-badge-off{background:var(--kwt-danger);color:var(--kwt-on-fill)}
.kwt-badge-test{background:var(--kwt-accent);color:var(--kwt-on-fill)}
.kwt-badge-warn{background:var(--kwt-warn);color:var(--kwt-on-fill)}
.kwt-badge-phase2{background:var(--kwt-line-strong);color:var(--kwt-text-muted);font-size:10px}
.btn-kwt{background:var(--kwt-primary);border:none;color:var(--kwt-on-fill);padding:8px 20px;border-radius:4px;font-family:'Montserrat',sans-serif;font-weight:700;font-size:12px;cursor:pointer;letter-spacing:.3px;transition:background .2s;display:inline-block;text-decoration:none}
.btn-kwt:hover{background:var(--kwt-primary-hover);color:var(--kwt-on-fill);text-decoration:none}
.btn-kwt:disabled{background:var(--kwt-primary-disabled);cursor:not-allowed}
.btn-kwt-outline{background:var(--kwt-surface);border:1.5px solid var(--kwt-primary);color:var(--kwt-primary);padding:7px 18px;border-radius:4px;font-family:'Montserrat',sans-serif;font-weight:700;font-size:12px;cursor:pointer;letter-spacing:.3px;transition:all .2s;display:inline-block;text-decoration:none}
.btn-kwt-outline:hover{background:var(--kwt-primary);color:var(--kwt-on-fill);text-decoration:none}
.btn-kwt-danger{background:var(--kwt-danger);border:none;color:var(--kwt-on-fill);padding:8px 18px;border-radius:4px;font-size:12px;cursor:pointer;font-family:'Montserrat',sans-serif;font-weight:700;transition:background .2s}
.btn-kwt-danger:hover{background:var(--kwt-danger-hover)}
.btn-kwt-muted{background:var(--kwt-surface-alt);border:1px solid var(--kwt-line-strong);color:var(--kwt-text);padding:8px 18px;border-radius:4px;font-size:12px;cursor:pointer;transition:all .2s;font-family:'Lato',sans-serif}
.btn-kwt-muted:hover{border-color:var(--kwt-primary);color:var(--kwt-primary)}
.kwt-form-group{margin-bottom:16px}
.kwt-form-group label{display:block;font-size:12px;font-weight:700;color:var(--kwt-text);margin-bottom:6px;font-family:'Montserrat',sans-serif;letter-spacing:.2px}
.kwt-form-group input[type=text],.kwt-form-group input[type=password],.kwt-form-group textarea,.kwt-form-group select{width:100%;max-width:420px;padding:8px 12px;border:1px solid var(--kwt-line-strong);border-radius:4px;font-size:13px;color:var(--kwt-text);font-family:'Lato',sans-serif;transition:border .2s;box-sizing:border-box}
.kwt-form-group input:focus,.kwt-form-group textarea:focus,.kwt-form-group select:focus{border-color:var(--kwt-primary);outline:none;box-shadow:0 0 0 3px var(--kwt-ring)}
.kwt-form-group textarea{min-height:80px;resize:vertical}
.kwt-form-group .kwt-notice{color:var(--kwt-text-muted);font-size:12px;margin-top:4px}
.kwt-toggle-row{display:flex;align-items:center;gap:12px;padding:10px 0}
.kwt-toggle-row .kwt-toggle-info h4{margin:0 0 2px;font-size:13px;font-weight:700;font-family:'Montserrat',sans-serif}
.kwt-toggle-row .kwt-toggle-info p{margin:0;font-size:12px;color:var(--kwt-text-muted)}
.kwt-switch{position:relative;display:inline-block;width:44px;height:24px;flex-shrink:0}
.kwt-switch input{opacity:0;width:0;height:0}
.kwt-slider{position:absolute;cursor:pointer;inset:0;background:var(--kwt-switch-off);border-radius:24px;transition:.3s}
.kwt-slider:before{content:'';position:absolute;width:18px;height:18px;left:3px;bottom:3px;background:var(--kwt-knob);border-radius:50%;transition:.3s}
.kwt-switch input:checked+.kwt-slider{background:var(--kwt-primary)}
.kwt-switch input:checked+.kwt-slider:before{transform:translateX(20px)}
.kwt-table{width:100%;border-collapse:collapse;font-size:13px}
.kwt-table th{background:var(--kwt-surface-head);padding:10px 12px;text-align:start;font-family:'Montserrat',sans-serif;font-size:11px;text-transform:uppercase;letter-spacing:.4px;color:var(--kwt-text-muted);border-bottom:2px solid var(--kwt-line-2);font-weight:700;white-space:nowrap}
.kwt-table td{padding:10px 12px;border-bottom:1px solid var(--kwt-line-soft);color:var(--kwt-text);vertical-align:middle}
.kwt-table tr:last-child td{border-bottom:none}
.kwt-table tr:hover td{background:var(--kwt-hover)}
.kwt-result-ok{color:var(--kwt-ok);font-weight:700}
.kwt-result-err{color:var(--kwt-danger);font-weight:700}
.kwt-alert{padding:12px 16px;border-radius:4px;margin-bottom:20px;font-size:13px;line-height:1.5}
.kwt-alert-info{background:var(--kwt-info-bg);border-inline-start:4px solid var(--kwt-primary);color:var(--kwt-info-text)}
.kwt-alert-success{background:var(--kwt-ok-bg);border-inline-start:4px solid var(--kwt-ok);color:var(--kwt-ok-text)}
.kwt-alert-danger{background:var(--kwt-danger-bg);border-inline-start:4px solid var(--kwt-danger);color:var(--kwt-danger-text)}
.kwt-msg{display:none;padding:10px 14px;border-radius:4px;font-size:13px;margin-top:12px}
.kwt-actions-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.kwt-separator{border:none;border-top:1px solid var(--kwt-line-soft);margin:20px 0}
.kwt-subtabs{display:flex;gap:0;border-bottom:1px solid var(--kwt-line-2);margin-bottom:20px}
.kwt-subtabs a{padding:8px 16px;font-size:11px;font-family:'Montserrat',sans-serif;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--kwt-text-muted);text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px;transition:all .2s}
.kwt-subtabs a:hover{color:var(--kwt-primary);text-decoration:none}
.kwt-subtabs a.active{color:var(--kwt-primary);border-bottom-color:var(--kwt-primary)}
.kwt-pagination{display:flex;gap:6px;align-items:center;margin-top:16px;flex-wrap:wrap}
.kwt-pagination a,.kwt-pagination span{padding:5px 10px;border:1px solid var(--kwt-line-strong);border-radius:4px;font-size:12px;color:var(--kwt-text);text-decoration:none;transition:all .2s}
.kwt-pagination a:hover{border-color:var(--kwt-primary);color:var(--kwt-primary);text-decoration:none}
.kwt-pagination span.current{background:var(--kwt-primary);border-color:var(--kwt-primary);color:var(--kwt-on-fill)}
.kwt-ph-table{width:100%;border-collapse:collapse;font-size:13px}
.kwt-ph-table th{background:var(--kwt-primary-wash);padding:8px 12px;text-align:start;font-family:'Montserrat',sans-serif;font-size:11px;text-transform:uppercase;color:var(--kwt-primary);border-bottom:1px solid var(--kwt-primary-wash-line);font-weight:700}
.kwt-ph-table td{padding:8px 12px;border-bottom:1px solid var(--kwt-surface-alt)}
code.kwt-ph{background:var(--kwt-primary-wash);color:var(--kwt-primary-deep);padding:2px 6px;border-radius:3px;font-family:monospace;font-size:12px}
.kwt-setup-step{display:flex;gap:14px;align-items:flex-start;padding:14px 0;border-bottom:1px solid var(--kwt-surface-alt)}
.kwt-setup-step:last-child{border-bottom:none}
.kwt-step-num{min-width:28px;width:28px;height:28px;background:var(--kwt-primary);color:var(--kwt-on-fill);border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Montserrat',sans-serif;font-weight:700;font-size:13px}
.kwt-step-content h4{margin:0 0 4px;font-family:'Montserrat',sans-serif;font-size:13px;font-weight:700;color:var(--kwt-text)}
.kwt-step-content p{margin:0;font-size:13px;color:var(--kwt-text-2);line-height:1.5}
.kwt-integration-item{display:flex;align-items:center;justify-content:space-between;padding:14px 0;border-bottom:1px solid var(--kwt-surface-alt);gap:16px}
.kwt-integration-item:last-child{border-bottom:none}
.kwt-integration-info h4{margin:0 0 3px;font-size:13px;font-weight:700;font-family:'Montserrat',sans-serif}
.kwt-integration-info p{margin:0;font-size:12px;color:var(--kwt-text-muted)}
.kwt-coming-soon{opacity:.45}
.kwt-tpl-event{padding:20px;border:1px solid var(--kwt-line);border-radius:4px;margin-bottom:16px}
.kwt-tpl-event-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;gap:12px}
.kwt-tpl-event-title{font-family:'Montserrat',sans-serif;font-weight:700;font-size:13px;color:var(--kwt-text)}
.kwt-tpl-event-desc{font-size:12px;color:var(--kwt-text-muted);margin-top:2px}
.kwt-tpl-textarea{width:100%;padding:10px 12px;border:1px solid var(--kwt-line-strong);border-radius:4px;font-size:13px;font-family:'Lato',sans-serif;resize:vertical;min-height:90px;box-sizing:border-box;transition:border .2s}
.kwt-tpl-textarea:focus{border-color:var(--kwt-primary);outline:none;box-shadow:0 0 0 3px var(--kwt-ring)}
.kwt-tpl-lang{display:block;font-size:12px;font-weight:700;margin:8px 0 4px}
.kwt-tpl-ph-list{font-size:11px;color:var(--kwt-text-faint);margin-top:8px}
.kwt-char-count{font-size:11px;color:var(--kwt-text-faint);text-align:end;margin-top:4px}
.kwt-row{display:flex;gap:20px;flex-wrap:wrap}
.kwt-col{flex:1;min-width:220px}
@media(max-width:640px){.kwt-stat-grid{grid-template-columns:1fr 1fr}.kwt-tabbar a{padding:8px 12px;font-size:10px}}
/* read-only roles (Settings > Access): disabled controls look disabled */
/* phone numbers, URLs, codes and user names stay left to right inside an Arabic screen */
.kwt-ltr,.kwt-wrap code{direction:ltr;unicode-bidi:isolate}
/* an empty left-to-right field shows its Arabic placeholder right-to-left */
.kwt-wrap[dir="rtl"] [dir="ltr"]:placeholder-shown{direction:rtl}
.kwt-ltr,code.kwt-ph{display:inline-block}
/* Arabic: letter spacing breaks joined letters; Lato and Montserrat have no Arabic glyphs */
.kwt-wrap[dir=rtl],.kwt-wrap[dir=rtl] :not(code){font-family:'Cairo',sans-serif!important;letter-spacing:0!important}
.kwt-wrap[dir=rtl] .kwt-slider:before{left:auto;right:3px}
.kwt-wrap[dir=rtl] .kwt-switch input:checked+.kwt-slider:before{transform:translateX(-20px)}
.btn-kwt-outline:disabled,.btn-kwt-danger:disabled,.kwt-switch input:disabled+.kwt-slider{opacity:.5;cursor:not-allowed}
</style>
