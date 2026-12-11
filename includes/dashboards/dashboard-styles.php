<?php
/**
 * ChameFlow AI - Dashboard Styles
 * CSS and JavaScript for the dashboard interface.
 *
 * @package ChameFlow AI
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

if (!function_exists('chamelearn_get_dashboard_css')) {
    function chamelearn_get_dashboard_css() {
        return '
        .chamelearn-modal-subject-name:empty { display: none; }
        .chamelearn-modal .sm-hint:empty { display: none; }

        /* Modal overlay must cover the viewport even when the theme wraps the
           dashboard in a narrower content column (the panel was clipped before). */
        .chamelearn-dashboard .chamelearn-modal,
        body .chamelearn-modal {
            position: fixed;
            inset: 0;
            width: 100vw;
            max-width: 100vw;
            height: 100vh;
            margin: 0;
            padding: 20px;
        }
        .chamelearn-dashboard .chamelearn-modal-content,
        body .chamelearn-modal-content {
            margin: auto;
            max-height: 90vh;
            overflow-y: auto;
        }

        :root {
            --sm-primary: var(--cl-primary-600);
            --sm-primary-dark: var(--cl-primary-600);
            --sm-secondary: var(--cl-primary-600);
            --sm-accent: var(--cl-info);
            --chamelearn-success: var(--cl-success);
            --sm-warning: var(--cl-xp);
            --sm-danger: var(--cl-danger);
            --sm-text-dark: var(--cl-ink);
            --sm-text-medium: var(--cl-ink-2);
            --sm-text-light: var(--cl-ink-3);
            --sm-bg-card: var(--cl-surface);
            --sm-shadow-lg: 0 20px 60px rgba(99, 102, 241, 0.18);
        }

        .chamelearn-dashboard { 
            font-family: "Cairo", "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; 
            direction: inherit; 
            max-width: 1440px; 
            margin: 0 auto; 
            padding: 30px; 
            background: linear-gradient(135deg, var(--cl-bg) 0%, var(--cl-line) 100%); 
            min-height: 100vh; 
        }
        
        .chamelearn-dashboard-header { 
            background: linear-gradient(135deg, var(--cl-primary-600) 0%, var(--cl-primary-600) 100%); 
            border-radius: 24px; 
            padding: 50px 40px; 
            margin-bottom: 40px; 
            box-shadow: 0 25px 70px rgba(102, 126, 234, 0.35); 
            color: var(--cl-on-primary, #fff); 
            position: relative;
            overflow: hidden;
        }
        
        .chamelearn-dashboard-header::before {
            content: "";
            position: absolute;
            top: 0; right: 0; left: 0; bottom: 0;
            background: color-mix(in srgb, var(--cl-surface) 5%, transparent);
            pointer-events: none;
        }
        
        .chamelearn-header-content { position: relative; z-index: 1; }
        
        .chamelearn-header-content h1 { 
            font-size: 38px; 
            margin: 0 0 12px 0; 
            font-weight: 800; 
            display: flex; 
            align-items: center; 
            gap: 15px;
            text-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            letter-spacing: -0.02em;
        }
        
        .chamelearn-header-content h1 i { 
            font-size: 42px;
            filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.2));
        }
        
        .chamelearn-header-content p { 
            font-size: 18px; 
            opacity: 0.95; 
            margin: 0;
            font-weight: 600;
        }
        
        .chamelearn-header-stats { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
            gap: 20px; 
            margin-top: 35px;
            position: relative;
            z-index: 1;
        }
        
        .sm-stat-card { 
            background: color-mix(in srgb, var(--cl-surface) 95%, transparent); 
            backdrop-filter: blur(20px); 
            border-radius: 18px; 
            padding: 25px 20px; 
            display: flex; 
            align-items: center; 
            gap: 18px; 
            border: 1px solid rgba(255, 255, 255, 0.5); 
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
        }
        
        .sm-stat-card:hover { 
            transform: translateY(-6px); 
            background: var(--cl-surface);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.12);
        }
        
        .sm-stat-icon { 
            font-size: 36px; 
            color: var(--sm-primary);
            flex-shrink: 0;
            width: 60px; height: 60px;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1) 0%, rgba(118, 75, 162, 0.1) 100%);
            border-radius: 14px;
        }
        
        .sm-stat-info { min-width: 0; }
        .sm-stat-number { 
            font-size: 36px; 
            font-weight: 800; 
            line-height: 1;
            color: var(--sm-text-dark);
            margin-bottom: 6px;
            letter-spacing: -0.02em;
        }
        
        .sm-stat-label { 
            font-size: 14px; 
            color: var(--sm-text-medium);
            font-weight: 600;
        }
        
        /* A grid track defaults to min-content, so one wide child stretched the whole dashboard
           to 923px inside a 390px viewport. Pin the track to the viewport and let children shrink. */
        .chamelearn-dashboard-content { display: grid; grid-template-columns: minmax(0, 1fr); gap: 30px; }
        .chamelearn-dashboard-content > *, .sm-section, .sm-subjects-grid > *, .sm-subject-card { min-width: 0; }
        .sm-notice, .sm-section h2, .sm-subject-card h3, .sm-score-header h4 { overflow-wrap: anywhere; }
        
        .sm-section { 
            background: var(--sm-bg-card); 
            border-radius: 20px; 
            padding: 35px; 
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.06);
            border: 1px solid rgba(0, 0, 0, 0.04);
        }
        
        .sm-section h2 { 
            font-size: 24px; 
            margin: 0 0 25px 0; 
            color: var(--sm-text-dark); 
            font-weight: 800; 
            display: flex; 
            align-items: center; 
            gap: 10px;
            letter-spacing: -0.01em;
        }
        
        .sm-section h2 i { color: var(--sm-primary); font-size: 28px; }
        
        .sm-section-header { 
            display: flex; justify-content: space-between; align-items: center; 
            margin-bottom: 25px; flex-wrap: wrap; gap: 15px; 
        }
        
        .sm-empty { text-align: center; padding: 40px; color: var(--sm-text-light); font-size: 16px; font-weight: 600; }
        
        .sm-lms-status-badge { 
            display: inline-flex; align-items: center; gap: 10px; 
            background: color-mix(in srgb, var(--cl-surface) 95%, transparent); backdrop-filter: blur(10px); 
            padding: 12px 20px; border-radius: 30px; margin-top: 20px; 
            border: 1px solid rgba(255, 255, 255, 0.4); font-size: 14px; font-weight: 700;
            color: var(--sm-text-dark);
        }
        
        .sm-notice { 
            padding: 18px 22px; border-radius: 14px; margin-bottom: 25px; 
            display: flex; align-items: flex-start; gap: 12px; font-size: 14px; font-weight: 600;
        }
        .sm-notice-info { background: var(--cl-info-soft); color: var(--cl-info); border: 1px solid var(--cl-info-line); }
        .sm-notice i { font-size: 20px; margin-top: 2px; flex-shrink: 0; }
        
        .sm-categories-filter { display: flex; gap: 10px; margin-bottom: 25px; flex-wrap: wrap; }
        .sm-filter-chip { 
            padding: 10px 18px; border: 1px solid var(--cl-line); background: var(--cl-surface); 
            border-radius: 30px; cursor: pointer; font-weight: 700; color: var(--sm-text-medium); 
            transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; font-size: 13px;
        }
        .sm-filter-chip:hover { border-color: var(--sm-primary); color: var(--sm-primary); transform: translateY(-2px); }
        .sm-filter-chip.active { 
            background: linear-gradient(135deg, var(--cl-primary-600) 0%, var(--cl-primary-600) 100%); color: var(--cl-on-primary, #fff); border-color: transparent; 
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
        }
        
        .sm-empty-state { 
            text-align: center; padding: 60px 30px; grid-column: 1 / -1;
            background: var(--cl-bg); border-radius: 16px; border: 2px dashed var(--cl-line-strong);
        }
        .sm-empty-state i { font-size: 64px; color: var(--cl-ink-3); margin-bottom: 20px; }
        .sm-empty-state h3 { font-size: 22px; color: var(--sm-text-dark); margin: 0 0 10px 0; font-weight: 700; }
        .sm-empty-state p { color: var(--sm-text-light); font-size: 15px; max-width: 400px; margin: 0 auto; }
        
        .sm-top-section { background: var(--cl-success-soft) !important; border: 2px solid var(--cl-success-line) !important; }
        .sm-top-subjects-grid { display: grid; gap: 18px; }
        .sm-top-subject-card { 
            display: flex; align-items: center; gap: 20px; padding: 22px; 
            background: var(--cl-surface); border-radius: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); 
            transition: all 0.3s; border: 1px solid var(--cl-surface-2);
        }
        .sm-top-subject-card:hover { transform: translateX(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); border-color: var(--sm-primary); }
        .sm-top-rank { 
            width: 56px; height: 56px; border-radius: 50%; display: flex; align-items: center; 
            justify-content: center; color: var(--cl-on-primary, #fff); font-weight: 800; font-size: 22px; flex-shrink: 0; 
        }
        .sm-top-info h3 { margin: 0 0 8px 0; color: var(--sm-text-dark); font-size: 18px; font-weight: 700; }
        .sm-top-stats { display: flex; gap: 15px; flex-wrap: wrap; font-size: 13px; color: var(--sm-text-light); font-weight: 600; }
        .sm-top-stats strong { color: var(--sm-text-dark); font-size: 15px; }
        
        .sm-grade-badge { 
            padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 700; 
            display: inline-flex; align-items: center; gap: 5px; color: var(--cl-on-primary, #fff); 
        }
        .grade-excellent { background: var(--cl-success); } .grade-very-good { background: var(--cl-info); }
        .grade-good { background: var(--cl-primary-500); } .grade-pass { background: var(--cl-xp); }
        .grade-needs-work { background: var(--cl-danger); } .grade-not-started { background: var(--cl-ink-3); }
        
        .sm-progress-section { margin: 18px 0; padding: 16px; background: var(--cl-bg); border-radius: 14px; border: 1px solid var(--cl-surface-2); }
        .sm-progress-label { display: flex; justify-content: space-between; margin-bottom: 10px; font-size: 14px; font-weight: 700; color: var(--sm-text-dark); }
        
        .chamelearn-btn { 
            padding: 12px 24px; border: none; border-radius: 12px; font-weight: 700; 
            cursor: pointer; transition: all 0.2s; font-size: 14px; display: inline-flex; 
            align-items: center; gap: 8px; text-decoration: none;
        }
        .chamelearn-btn-primary { background: linear-gradient(135deg, var(--cl-primary-600) 0%, var(--cl-primary-600) 100%); color: var(--cl-on-primary, #fff); }
        .chamelearn-btn-primary:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4); color: var(--cl-on-primary, #fff); }
        .chamelearn-btn-secondary { background: var(--cl-surface); color: var(--sm-primary); border: 2px solid var(--sm-primary); }
        .chamelearn-btn-secondary:hover { background: var(--sm-primary); color: var(--cl-on-primary, #fff); }
        .chamelearn-btn-ghost { background: var(--cl-surface-2); color: var(--sm-text-medium); }
        .chamelearn-btn-sm { padding: 8px 14px; border: none; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s; }
        .chamelearn-btn-full { width: 100%; justify-content: center; margin-top: 18px; padding: 14px; font-size: 15px; }
        
        .sm-icon-btn { background: none; border: none; font-size: 18px; cursor: pointer; padding: 8px; opacity: 0.7; transition: all 0.2s; color: var(--sm-primary); border-radius: 8px; }
        .sm-icon-btn:hover { opacity: 1; background: var(--cl-info-soft); transform: scale(1.1); }
        
        .sm-subjects-grid { 
            display: grid; 
            grid-template-columns: repeat(3, 1fr); 
            gap: 25px; 
        }
        
        .sm-subject-card { 
            background: var(--cl-surface); border-radius: 18px; padding: 25px; 
            border: 1px solid var(--cl-line); cursor: pointer; transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
        }
        .sm-subject-card:hover { border-color: var(--sm-primary); transform: translateY(-6px); box-shadow: 0 15px 35px rgba(102, 126, 234, 0.15); }
        .sm-subject-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
        .sm-subject-header h3 { font-size: 18px; font-weight: 700; color: var(--sm-text-dark); margin: 0; flex: 1; }
        .sm-subject-actions { display: flex; gap: 6px; }
        .sm-subject-thumbnail { width: 100%; height: 150px; border-radius: 14px; overflow: hidden; margin-bottom: 18px; background: linear-gradient(135deg, var(--cl-primary-600) 0%, var(--cl-primary-600) 100%); }
        .sm-subject-thumbnail img { width: 100%; height: 100%; object-fit: cover; }
        
        .sm-subject-details { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 20px; }
        .sm-detail { text-align: center; padding: 14px; background: var(--cl-bg); border-radius: 12px; border: 1px solid var(--cl-surface-2); }
        .sm-detail-label { font-size: 12px; color: var(--sm-text-light); margin-bottom: 6px; display: flex; align-items: center; justify-content: center; gap: 4px; font-weight: 600; }
        .sm-detail-value { font-size: 24px; font-weight: 800; color: var(--sm-primary); letter-spacing: -0.02em; }
        
        .sm-progress-bar { height: 8px; background: var(--cl-line); border-radius: 10px; overflow: hidden; position: relative; }
        .sm-progress-fill { height: 100%; background: linear-gradient(90deg, var(--cl-primary-600) 0%, var(--cl-primary-600) 100%); border-radius: 10px; transition: width 0.6s cubic-bezier(0.4, 0, 0.2, 1); position: relative; }
        .sm-progress-fill::after {
            content: ""; position: absolute; top: 0; left: 0; right: 0; bottom: 0;
            background: linear-gradient(90deg, transparent 0%, rgba(255,255,255,0.3) 50%, transparent 100%);
            animation: smShimmer 2.5s infinite;
        }
        @keyframes smShimmer { 0% { transform: translateX(-100%); } 100% { transform: translateX(100%); } }
        
        .sm-subject-footer { text-align: center; margin-top: 18px; padding-top: 18px; border-top: 1px solid var(--cl-line); color: var(--sm-text-light); font-size: 13px; font-weight: 600; }
        
        .sm-top-students { display: grid; gap: 18px; }
        .sm-student-card { 
            display: flex; flex-wrap: wrap; align-items: center; gap: 20px; padding: 22px; min-width: 0; 
            background: var(--cl-bg); border-radius: 16px; border: 1px solid var(--cl-line); transition: all 0.3s;
        }
        .sm-student-card:hover { border-color: var(--sm-primary); transform: translateX(-5px); box-shadow: 0 8px 25px rgba(102, 126, 234, 0.15); }
        .sm-rank { font-size: 32px; font-weight: 800; color: var(--sm-primary); min-width: 50px; text-align: center; }
        .sm-student-info { flex: 1 1 160px; min-width: 0; }
        .sm-student-name, .sm-student-email { overflow-wrap: anywhere; }
        .sm-student-name { font-size: 17px; font-weight: 700; color: var(--sm-text-dark); margin-bottom: 4px; }
        .sm-student-email { font-size: 13px; color: var(--sm-text-light); }
        .sm-student-stats { display: flex; flex-wrap: wrap; gap: 25px; }
        .sm-stat { text-align: center; }
        .sm-stat-value { font-size: 22px; font-weight: 800; color: var(--sm-primary); display: block; }
        .sm-stat-label { font-size: 11px; color: var(--sm-text-light); margin-top: 4px; font-weight: 600; }
        
        .sm-focus-section { background: var(--cl-warning-soft); border: 2px solid var(--cl-warning-line); }
        .sm-focus-description { color: var(--cl-warning); margin-bottom: 20px; font-size: 15px; font-weight: 600; }
        .sm-focus-cards { display: grid; gap: 18px; }
        .sm-focus-card { 
            display: flex; align-items: flex-start; gap: 20px; padding: 22px; 
            background: var(--cl-surface); border-radius: 16px; border: 2px solid var(--cl-warning-line); transition: all 0.3s;
        }
        .sm-focus-card:hover { transform: translateX(-5px); box-shadow: 0 8px 25px rgba(251, 146, 60, 0.15); }
        .sm-focus-icon { font-size: 40px; color: var(--cl-warning); width: 60px; height: 60px; display: flex; align-items: center; justify-content: center; background: var(--cl-warning-soft); border-radius: 50%; flex-shrink: 0; }
        .sm-focus-info { flex: 1; }
        .sm-focus-info h3 { font-size: 18px; font-weight: 700; color: var(--sm-text-dark); margin: 0 0 12px 0; }
        .sm-focus-info p { margin: 6px 0; color: var(--sm-text-medium); font-size: 14px; font-weight: 600; }
        .sm-encouragement { color: var(--cl-warning) !important; font-weight: 700; display: flex; align-items: center; gap: 8px; font-size: 14px; margin-top: 12px; }
        
        .sm-recent-scores { display: grid; gap: 18px; }
        .sm-score-card { padding: 22px; background: var(--cl-bg); border-radius: 16px; border: 1px solid var(--cl-line); transition: all 0.3s; }
        .sm-score-card:hover { border-color: var(--sm-primary); transform: translateX(-5px); }
        .sm-score-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
        .sm-score-header h4 { font-size: 17px; font-weight: 700; color: var(--sm-text-dark); margin: 0; }
        .sm-score-date { font-size: 13px; color: var(--sm-text-light); display: flex; align-items: center; gap: 5px; font-weight: 600; }
        .sm-score-details { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
        .sm-score-subject { font-size: 13px; color: var(--sm-text-light); font-weight: 600; }
        .sm-score-result { font-size: 18px; font-weight: 800; padding: 8px 16px; border-radius: 12px; }
        .sm-score-result.excellent { background: var(--cl-success-soft); color: var(--cl-success); }
        .sm-score-result.good { background: var(--cl-warning-soft); color: var(--cl-warning); }
        .sm-score-result.needs-work { background: var(--cl-danger-soft); color: var(--cl-danger); }
        
        .sm-settings-form { max-width: 500px; }
        .sm-form-group { margin-bottom: 22px; }
        .sm-form-group label { display: block; margin-bottom: 8px; font-weight: 700; color: var(--sm-text-dark); font-size: 14px; }
        .sm-select { width: 100%; padding: 12px 16px; border: 2px solid var(--cl-line); border-radius: 12px; font-size: 15px; font-weight: 600; color: var(--sm-text-dark); transition: all 0.2s; background: var(--cl-surface); }
        .sm-select:focus { outline: none; border-color: var(--sm-primary); box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1); }
        
        .sm-switch { position: relative; display: inline-block; width: 56px; height: 30px; }
        .sm-switch input { opacity: 0; width: 0; height: 0; }
        .sm-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--cl-line-strong); transition: 0.3s; border-radius: 30px; }
        .sm-slider:before { position: absolute; content: ""; height: 24px; width: 24px; left: 3px; bottom: 3px; background-color: var(--cl-surface); transition: 0.3s; border-radius: 50%; box-shadow: 0 2px 4px rgba(0,0,0,0.2); }
        input:checked + .sm-slider { background: linear-gradient(135deg, var(--cl-primary-600) 0%, var(--cl-primary-600) 100%); }
        input:checked + .sm-slider:before { transform: translateX(26px); }
        
        .chamelearn-modal { 
            display: none; position: fixed; z-index: 10000; left: 0; top: 0; 
            width: 100%; height: 100%; background-color: rgba(15, 23, 42, 0.6); 
            align-items: center; justify-content: center;
            backdrop-filter: blur(4px);
            overflow-y: auto;
            padding: 20px;
        }
        
        .chamelearn-modal-content { 
            background: var(--cl-surface); padding: 35px; border-radius: 20px; 
            max-width: 600px; width: 100%; max-height: 90vh;
            animation: smSlideUp 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.1);
            overflow-y: auto;
        }
        
        .chamelearn-modal-content::-webkit-scrollbar { width: 8px; }
        .chamelearn-modal-content::-webkit-scrollbar-track { background: var(--cl-surface-2); border-radius: 10px; }
        .chamelearn-modal-content::-webkit-scrollbar-thumb { background: linear-gradient(135deg, var(--cl-primary-600) 0%, var(--cl-primary-600) 100%); border-radius: 10px; }
        
        .chamelearn-modal-large .chamelearn-modal-content { max-width: 900px; }
        
        .chamelearn-modal-body { 
            max-height: none; 
            overflow-y: visible; 
            padding-right: 4px;
        }
        
        .chamelearn-modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; }
        .chamelearn-modal-header h3 { margin: 0; font-size: 22px; display: flex; align-items: center; gap: 10px; color: var(--sm-text-dark); font-weight: 800; }
        .chamelearn-modal-content h3 { margin: 0 0 22px 0; font-size: 22px; color: var(--sm-text-dark); display: flex; align-items: center; gap: 10px; font-weight: 800; }
        .chamelearn-modal-subject-name { background: var(--cl-info-soft); padding: 12px 18px; border-radius: 12px; color: var(--sm-primary); font-weight: 700; margin-bottom: 22px; font-size: 15px; border: 1px solid var(--cl-info-line); }
        .sm-close { background: none; border: none; font-size: 28px; cursor: pointer; color: var(--sm-text-light); transition: all 0.2s; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; border-radius: 10px; }
        .sm-close:hover { background: var(--cl-danger-soft); color: var(--sm-danger); transform: rotate(90deg); }
        .sm-input { width: 100%; padding: 12px 16px; border: 2px solid var(--cl-line); border-radius: 12px; font-size: 15px; margin-bottom: 22px; box-sizing: border-box; font-weight: 600; color: var(--sm-text-dark); transition: all 0.2s; }
        .sm-input:focus { outline: none; border-color: var(--sm-primary); box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1); }
        .chamelearn-modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 22px; }
        
        .sm-details-tabs { display: flex; gap: 10px; margin-bottom: 22px; border-bottom: 2px solid var(--cl-line); padding-bottom: 0; }
        .sm-tab-btn { padding: 12px 20px; background: none; border: none; border-bottom: 3px solid transparent; cursor: pointer; font-weight: 700; color: var(--sm-text-light); transition: all 0.2s; font-size: 14px; display: flex; align-items: center; gap: 8px; border-radius: 10px 10px 0 0; }
        .sm-tab-btn:hover { color: var(--sm-primary); background: var(--cl-info-soft); }
        .sm-tab-btn.active { color: var(--sm-primary); border-bottom-color: var(--sm-primary); background: var(--cl-info-soft); }
        .sm-tab-content { display: none; }
        .sm-tab-content.active { display: block; animation: fadeIn 0.3s; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
        
        .sm-subject-summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-bottom: 25px; padding: 22px; background: var(--cl-info-soft); border-radius: 16px; border: 2px solid var(--cl-info-line); }
        .sm-summary-item { display: flex; align-items: center; gap: 12px; padding: 14px; background: var(--cl-surface); border-radius: 14px; box-shadow: 0 2px 8px rgba(0,0,0,0.04); transition: all 0.2s; }
        .sm-summary-item:hover { transform: translateY(-2px); box-shadow: 0 6px 15px rgba(0,0,0,0.08); }
        .sm-summary-item i { font-size: 28px; color: var(--sm-primary); }
        .sm-summary-item strong { font-size: 24px; font-weight: 800; color: var(--sm-text-dark); display: block; line-height: 1; }
        .sm-summary-item span { font-size: 12px; color: var(--sm-text-light); font-weight: 600; margin-top: 3px; }
        
        .sm-lms-link-box { background: var(--cl-info-soft); padding: 14px 20px; border-radius: 14px; margin-bottom: 22px; display: flex; align-items: center; gap: 10px; border: 2px solid var(--cl-info-line); }
        .sm-lms-link-box a { color: var(--cl-info); font-weight: 700; text-decoration: none; font-size: 14px; transition: all 0.2s; }
        .sm-lms-link-box a:hover { text-decoration: underline; }
        
        .chamelearn-lessons-list, .sm-students-list { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; }
        .chamelearn-lessons-list > *, .sm-students-list > * { min-width: 0; }
        .chamelearn-lesson-item, .sm-student-item { display: flex; justify-content: space-between; align-items: center; padding: 16px 18px; background: var(--cl-bg); border-radius: 12px; transition: all 0.2s; gap: 15px; flex-wrap: wrap; border: 1px solid var(--cl-surface-2); }
        .chamelearn-lesson-item:hover, .sm-student-item:hover { background: var(--cl-info-soft); transform: translateX(-4px); border-color: var(--cl-info-line); }
        .chamelearn-lesson-info, .sm-student-info-col { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 200px; }
        .chamelearn-lesson-info small, .sm-student-info-col small { color: var(--sm-text-light); font-size: 12px; font-weight: 600; }
        .chamelearn-lesson-meta, .sm-student-stats-col { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 6px; }
        .chamelearn-lesson-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        
        .sm-badge-sm { padding: 5px 10px; background: var(--cl-surface); border-radius: 8px; font-size: 11px; font-weight: 700; border: 1px solid var(--cl-line); display: inline-flex; align-items: center; gap: 5px; }
        .sm-badge-primary { background: var(--cl-info-soft); color: var(--cl-info); border-color: var(--cl-info-line); }
        .sm-badge-success { background: var(--cl-success-soft); color: var(--cl-success); border-color: var(--cl-success-line); }
        .sm-badge-warning { background: var(--cl-warning-soft); color: var(--cl-warning); border-color: var(--cl-warning-line); }
        .sm-badge-info { background: var(--cl-primary-100); color: var(--cl-primary-900); border-color: var(--cl-primary-200); }
        
        .sm-student-rank { font-size: 24px; font-weight: 800; color: var(--sm-primary); min-width: 40px; text-align: center; }
        .sm-student-lessons-list { display: grid; gap: 15px; }
        .sm-student-lesson-item { display: flex; justify-content: space-between; align-items: center; padding: 22px 24px; background: var(--cl-bg); border-radius: 16px; border: 2px solid var(--cl-line); transition: all 0.3s; }
        .sm-student-lesson-item:hover { border-color: var(--sm-primary); transform: translateX(-6px); box-shadow: 0 10px 25px rgba(102, 126, 234, 0.15); }
        .sm-student-lesson-info { flex: 1; }
        .sm-student-lesson-meta { display: flex; gap: 10px; margin-top: 10px; flex-wrap: wrap; }
        .sm-student-subject-card { text-align: center; }
        
        .sm-progress-fill.lesson-progress { background: linear-gradient(90deg, var(--cl-primary-600) 0%, var(--cl-info) 100%); }
        .sm-progress-fill.exercise-progress { background: linear-gradient(90deg, var(--cl-success) 0%, var(--cl-info) 100%); }
        
        @keyframes smSlideUp { from { transform: translateY(40px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        
        @media (max-width: 1024px) {
            .sm-subjects-grid { grid-template-columns: repeat(2, 1fr); }
            .chamelearn-header-content h1 { font-size: 32px; }
            .chamelearn-dashboard { padding: 25px; }
        }
        
        @media (max-width: 768px) {
            .sm-subjects-grid { grid-template-columns: 1fr; }
            .chamelearn-dashboard { padding: 15px; }
            .chamelearn-dashboard-header { padding: 30px 20px; border-radius: 18px; }
            .chamelearn-header-content h1 { font-size: 26px; flex-direction: column; align-items: flex-start; gap: 10px; }
            .chamelearn-header-content h1 i { font-size: 32px; }
            .chamelearn-header-stats { grid-template-columns: 1fr 1fr; gap: 12px; }
            .sm-stat-card { padding: 18px 15px; flex-direction: column; text-align: center; gap: 12px; }
            .sm-stat-icon { width: 50px; height: 50px; font-size: 28px; }
            .sm-stat-number { font-size: 28px; }
            .sm-section { padding: 25px 20px; border-radius: 16px; }
            .sm-section h2 { font-size: 20px; }
            .sm-subject-details { grid-template-columns: 1fr 1fr; }
            .sm-subject-summary { grid-template-columns: 1fr; }
            .sm-top-subject-card, .sm-focus-card, .sm-student-card { flex-direction: column; text-align: center; align-items: center; }
            .sm-student-stats { flex-direction: row; justify-content: center; width: 100%; }
            .chamelearn-lesson-item, .sm-student-item { flex-direction: column; align-items: flex-start; }
            .chamelearn-lesson-actions, .sm-student-stats-col { width: 100%; justify-content: flex-start; margin-top: 10px; }
            .chamelearn-modal-content { padding: 25px 20px; max-height: 95vh; }
        }
        
        @media (max-width: 480px) {
            .chamelearn-header-stats { grid-template-columns: 1fr; }
            .sm-section-actions { flex-wrap: wrap; gap: 10px; }
            .chamelearn-btn, .chamelearn-btn-full { max-width: 100%; }
            /* The student card stacks at 768; on a phone its stats were wrapping one per line with a
               25px gap, so the card read taller than the section around it. Keep the four stats on
               one row and tighten the air. */
            .sm-student-card { gap: 12px; padding: 16px; }
            .sm-rank { font-size: 26px; min-width: 0; }
            /* The four stats were each rendering 200px wide inside a 250px row, so flex wrapped them
               one per line and the card read three times its natural height. Grid tracks ignore the
               own width of the child, and the scoped selectors win over the older .sm-stat rules that a
               later stylesheet still carries. */
            .sm-top-students .sm-student-stats { flex-wrap: wrap; justify-content: center; gap: 10px 12px; width: 100%; }
            .sm-top-students .sm-stat { flex: 0 0 44%; min-width: 0; }
            .sm-top-students .sm-stat-value { font-size: 15px; }
            .sm-top-students .sm-stat-label { font-size: 10px; margin-top: 2px; }
            .sm-subject-details { grid-template-columns: 1fr; }
            .chamelearn-btn-full { font-size: 14px; padding: 12px; }
        }
        ';
    }
}

if (!function_exists('chamelearn_get_dashboard_js')) {
    function chamelearn_get_dashboard_js() {
        $ajax_url = admin_url('admin-ajax.php');
        $site_url = home_url();
        $nonce = wp_create_nonce('chamelearn_nonce');
        
        return '
        var ChameLearn_AJAX_URL = "' . esc_js($ajax_url) . '";
        var ChameLearn_SITE_URL = "' . esc_js($site_url) . '";
        var ChameLearn_NONCE = "' . esc_js($nonce) . '";
        
        window.ClNav = (function () {
            var stack = [];
            var forward = [];
            var batching = false;
            var skipConfirmOnce = false;
            function save() {
                try {
                    var s = [];
                    for (var i = 0; i < stack.length; i++) {
                        var l = stack[i];
                        s.push({ type: l.type, kind: l.kind || "", lessonId: l.lessonId || 0, subjectId: l.subjectId || 0, subjectName: l.subjectName || "", index: (typeof l.index === "number" ? l.index : -1) });
                    }
                    sessionStorage.setItem("clNavStack", JSON.stringify(s));
                } catch (e) {}
            }
            function top() { return stack.length ? stack[stack.length - 1] : null; }
            function mergedState(depth) {
                var ns = {};
                try { var base = history.state || {}; for (var k in base) { ns[k] = base[k]; } } catch (e) {}
                ns.clNav = 1;
                ns.depth = depth;
                return ns;
            }
            function pushStateFor(depth) { try { history.pushState(mergedState(depth), ""); } catch (e) {} }
            function replaceStateFor(depth) { try { history.replaceState(mergedState(depth), ""); } catch (e) {} }
            function sameLayer(t, layer) {
                if (!t) return false;
                if (!layer.dedupe) return false;
                if (t.type !== layer.type) return false;
                if (layer.type === "tab" || layer.type === "step") {
                    if (String(t.kind) !== String(layer.kind)) return false;
                    return String(t.index) === String(layer.index);
                }
                return String(t.lessonId) === String(layer.lessonId);
            }
            function push(layer) {
                if (batching) return;
                var t = top();
                if (sameLayer(t, layer)) {
                    t.close = layer.close;
                    if (layer.reopen) t.reopen = layer.reopen;
                    save();
                    return;
                }
                forward = [];
                stack.push(layer);
                layer.depth = stack.length;
                pushStateFor(layer.depth);
                save();
            }
            function forget(type) {
                for (var i = stack.length - 1; i >= 0; i--) { if (stack[i].type === type) stack.splice(i, 1); }
                save();
            }
            function exerciseRunning() {
                try {
                    if (!document.querySelector(".exercise-student-modal #cl-free-check")) return false;
                    var s = null;
                    if (window.ChameLearnExercisesStudent) {
                        if (window.ChameLearnExercisesStudent.getSession) s = window.ChameLearnExercisesStudent.getSession();
                    }
                    if (!s) return false;
                    return !s.completed;
                } catch (e) { return false; }
            }
            function leaveMessage() {
                var ar = false;
                try {
                    var m = {};
                    if (window.ChameLearnConfig) { m = window.ChameLearnConfig.i18n || {}; }
                    if (m.skipConfirm) { if (m.skipConfirm !== "Do you want to skip this question?") ar = true; }
                } catch (e) {}
                if (!ar) { var l = (document.documentElement.lang || "").toLowerCase(); ar = l.indexOf("ar") === 0; }
                return ar ? "لديك تمرين قيد الحل. هل تريد مغادرة التمرين؟ سيتم حفظ إجاباتك ويمكنك المتابعة لاحقاً." : "You have an exercise in progress. Leave it? Your answers are saved and you can continue later.";
            }
            function closeLayer(layer) {
                if (!layer) return;
                if (typeof layer.close !== "function") return;
                try { layer.close(); } catch (e) {}
            }
            function reopenLayer(layer) {
                if (!layer) return;
                if (typeof layer.reopen !== "function") return;
                batching = true;
                try { layer.reopen(); } catch (e) {}
                batching = false;
            }
            function isExerciseSection(layer) {
                if (!layer) return false;
                if (layer.type !== "section") return false;
                if (layer.kind !== "exercises") return false;
                return exerciseRunning();
            }
            // Step one UI level back or forward until the stack depth matches the history entry we landed on.
            function syncTo(depth, approved) {
                var guard = 0;
                while (stack.length > depth) {
                    guard++;
                    if (guard > 40) break;
                    var l = top();
                    if (isExerciseSection(l)) {
                        if (!approved) {
                            if (!window.confirm(leaveMessage())) { pushStateFor(l.depth || 1); return; }
                            approved = true;
                        }
                    }
                    stack.pop();
                    if (l) forward.push(l);
                    save();
                    closeLayer(l);
                }
                while (stack.length < depth) {
                    guard++;
                    if (guard > 80) break;
                    if (!forward.length) break;
                    var f = forward.pop();
                    stack.push(f);
                    reopenLayer(f);
                }
                save();
            }
            window.addEventListener("popstate", function (e) {
                var depth = 0;
                try {
                    if (e.state) { if (e.state.clNav) depth = e.state.depth || 0; }
                } catch (err) {}
                var approved = skipConfirmOnce;
                skipConfirmOnce = false;
                syncTo(depth, approved);
            });
            function requestClose(type) {
                var idx = -1;
                for (var i = stack.length - 1; i >= 0; i--) { if (stack[i].type === type) { idx = i; break; } }
                if (idx >= 0) {
                    var layer = stack[idx];
                    if (isExerciseSection(layer)) {
                        if (!window.confirm(leaveMessage())) return;
                        skipConfirmOnce = true;
                    }
                    var st = null;
                    try { st = history.state; } catch (e) {}
                    if (st) {
                        if (st.clNav) {
                            if ((st.depth || 0) > idx) { history.go(idx - (st.depth || 0)); return; }
                        }
                    }
                    syncTo(idx, skipConfirmOnce);
                    skipConfirmOnce = false;
                    return;
                }
                var el = document.getElementById(type);
                if (el) el.style.display = "none";
                forget(type);
            }
            function closeAll() {
                while (stack.length) { closeLayer(stack.pop()); }
                save();
            }
            // Collapse transient step layers (exercise questions after the results screen) and walk the browser
            // back to the entry that now matches the stack, so no stale question entries are left behind.
            function collapseSteps() {
                var removed = 0;
                while (stack.length > 0) {
                    if (stack[stack.length - 1].type !== "step") break;
                    closeLayer(stack.pop());
                    removed++;
                }
                save();
                if (removed > 0) { try { history.go(-removed); } catch (e) {} }
                return removed;
            }
            function restore() {
                var isReload = false;
                try {
                    var nav = performance.getEntriesByType ? performance.getEntriesByType("navigation")[0] : null;
                    if (nav) { isReload = nav.type === "reload"; }
                    else if (performance.navigation) { isReload = performance.navigation.type === 1; }
                } catch (e) {}
                var saved = null;
                try { saved = JSON.parse(sessionStorage.getItem("clNavStack") || "null"); } catch (e) {}
                try { sessionStorage.removeItem("clNavStack"); } catch (e) {}
                if (!isReload) return;
                if (!saved) return;
                if (!saved.length) return;
                var lesson = null, subject = null;
                for (var i = 0; i < saved.length; i++) {
                    if (saved[i].type === "lesson") lesson = saved[i];
                    if (saved[i].type === "smStudentLessonsModal") subject = saved[i];
                }
                var tries = 0;
                var timer = setInterval(function () {
                    tries++;
                    if (tries > 20) { clearInterval(timer); return; }
                    if (lesson) {
                        if (window.ChameLearnStudent) {
                            if (typeof window.ChameLearnStudent.loadLesson === "function") {
                                clearInterval(timer);
                                window.ChameLearnStudent.loadLesson(lesson.lessonId, lesson.subjectId);
                            }
                        }
                    } else if (subject) {
                        var btn = document.querySelector(".sm-view-subject-lessons[data-subject-id=\"" + subject.subjectId + "\"]");
                        if (btn) { clearInterval(timer); btn.click(); }
                    }
                }, 500);
            }
            function init() {
                replaceStateFor(0);
                restore();
            }
            if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", init); } else { init(); }
            return { push: push, requestClose: requestClose, forget: forget, closeAll: closeAll, collapseSteps: collapseSteps, _stack: function () { return stack.map(function (l) { return l.type + ":" + l.depth; }); } };
        })();
        
        function smFindTab(name) {
            var btns = document.querySelectorAll(".sm-tab-btn");
            for (var i = 0; i < btns.length; i++) { if (btns[i].getAttribute("data-tab") === name) return btns[i]; }
            return null;
        }
        // Tabs inside the subject view are navigation steps: Back returns to the previous tab and keeps the
        // view open, Forward returns to this tab. This lives here, not in the AJAX HTML, because innerHTML
        // never executes an inline script.
        function smShowTab(tabName, btn, opts) {
            opts = opts || {};
            var prevBtn = document.querySelector(".sm-tab-btn.active");
            var prevName = "";
            if (prevBtn) prevName = prevBtn.getAttribute("data-tab") || "";
            var useNav = false;
            if (!opts.fromNav) { if (window.ClNav) { if (prevName) { if (prevName !== tabName) useNav = true; } } }
            if (useNav) {
                window.ClNav.push({
                    type: "tab",
                    kind: tabName,
                    dedupe: true,
                    close: function () { var pb = smFindTab(prevName); if (pb) smShowTab(prevName, pb, { fromNav: true }); },
                    reopen: function () { var b = smFindTab(tabName); if (b) smShowTab(tabName, b, { fromNav: true }); }
                });
            }
            var contents = document.querySelectorAll(".sm-tab-content");
            for (var i = 0; i < contents.length; i++) contents[i].classList.remove("active");
            var buttons = document.querySelectorAll(".sm-tab-btn");
            for (var j = 0; j < buttons.length; j++) buttons[j].classList.remove("active");
            var target = document.getElementById("sm-tab-" + tabName);
            if (target) target.classList.add("active");
            if (btn) btn.classList.add("active");
        }
        function smCloseModal(modalId) {
            if (window.ClNav) { window.ClNav.requestClose(modalId); return; }
            var modal = document.getElementById(modalId);
            if (modal) modal.style.display = "none";
        }
        
        function smOpenAddLessonModal(subjectId, subjectName) {
            var subjectIdEl = document.getElementById("smLessonSubjectId");
            var subjectNameEl = document.getElementById("smLessonSubjectName");
            var titleEl = document.getElementById("smNewLessonTitle");
            var videoEl = document.getElementById("smNewLessonVideo");
            var modalEl = document.getElementById("smAddLessonModal");
            
            if (subjectIdEl) subjectIdEl.value = subjectId;
            if (subjectNameEl) subjectNameEl.textContent = "' . esc_js(__('Subject: ', 'chameflow-ai')) . '" + subjectName;
            if (titleEl) titleEl.value = "";
            if (videoEl) videoEl.value = "";
            if (modalEl) modalEl.style.display = "flex";
            
            setTimeout(function() { if (titleEl) titleEl.focus(); }, 100);
        }
        
        function smCreateLesson(triggerButton) {
            var subjectIdEl = document.getElementById("smLessonSubjectId");
            var titleEl = document.getElementById("smNewLessonTitle");
            var videoEl = document.getElementById("smNewLessonVideo");
            
            if (!subjectIdEl || !titleEl) { alert("' . esc_js(__('Error: Form elements not found', 'chameflow-ai')) . '"); return; }
            
            var subjectId = subjectIdEl.value;
            var title = titleEl.value.trim();
            var videoUrl = videoEl ? videoEl.value.trim() : "";
            
            if (!title) { alert("' . esc_js(__('Please enter lesson title', 'chameflow-ai')) . '"); return; }
            
            var formData = new FormData();
            formData.append("action", "chamelearn_create_from_dashboard");
            formData.append("nonce", ChameLearn_NONCE);
            formData.append("subject_id", subjectId);
            formData.append("title", title);
            formData.append("video_url", videoUrl);
            
            var btn = triggerButton || document.querySelector("#smAddLessonModal button.chamelearn-btn-primary");
            var originalText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = "<i class=\\"fa-solid fa-spinner fa-spin\\"></i> ' . esc_js(__('Creating...', 'chameflow-ai')) . '";
            
            fetch(ChameLearn_AJAX_URL, { method: "POST", body: formData })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    smCloseModal("smAddLessonModal");
                    if (window.ClNav) window.ClNav.forget("smAddLessonModal");
                    if (confirm("' . esc_js(__("Lesson created successfully!\n\nDo you want to open the lesson editor now?", "chameflow-ai")) . '")) {
                        smOpenLessonFloat(data.data.lesson_id, subjectId, "teacher");
                    } else {
                        location.reload();
                    }
                } else {
                    alert(data.data && data.data.message ? data.data.message : "' . esc_js(__('Failed to create lesson', 'chameflow-ai')) . '");
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            })
            .catch(function() {
                alert("' . esc_js(__('Connection error', 'chameflow-ai')) . '");
                btn.disabled = false;
                btn.innerHTML = originalText;
            });
        }
        function smOpenSubjectDetails(subjectId) {
            var modal = document.getElementById("smSubjectDetailsModal");
            var content = document.getElementById("smSubjectDetailsContent");
            var title = document.getElementById("smSubjectDetailsTitle");
            
            if (!modal || !content || !title) { console.error("[ChameFlow AI] Modal elements not found!"); return; }
            
            content.innerHTML = "<p class=\\"sm-empty\\"><i class=\\"fa-solid fa-spinner fa-spin\\"></i> ' . esc_js(__('Loading...', 'chameflow-ai')) . '</p>";
            modal.style.display = "flex";
            if (window.ClNav) window.ClNav.push({ type: "smSubjectDetailsModal", subjectId: subjectId, close: function () { var m = document.getElementById("smSubjectDetailsModal"); if (m) m.style.display = "none"; }, reopen: function () { var m = document.getElementById("smSubjectDetailsModal"); if (m) m.style.display = "flex"; } });
            
            fetch(ChameLearn_AJAX_URL + "?action=chamelearn_get_subject_details&subject_id=" + subjectId + "&nonce=" + ChameLearn_NONCE)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    title.innerHTML = "<i class=\\"fa-solid fa-book\\"></i> " + data.data.subject_name;
                    content.innerHTML = data.data.html;
                } else {
                    content.innerHTML = "<p class=\\"sm-empty\\">❌ " + (data.data.message || "' . esc_js(__('Failed to load', 'chameflow-ai')) . '") + "</p>";
                }
            })
            .catch(function() {
                content.innerHTML = "<p class=\\"sm-empty\\">❌ ' . esc_js(__('Connection error', 'chameflow-ai')) . '</p>";
            });
        }
        
        function smOpenLessonFloat(lessonId, subjectId, mode) {
            if (mode === "teacher") {
                if (!window.ChameFlow || typeof window.ChameFlow.init !== "function") {
                    alert("' . esc_js(__('Error: Teacher interface not available. Please refresh the page.', 'chameflow-ai')) . '");
                    return;
                }
                var existing = document.getElementById("chamelearn-floating-interface");
                if (existing) existing.remove();
                
                var floatingInterface = document.createElement("div");
                floatingInterface.id = "chamelearn-floating-interface";
                floatingInterface.className = "chamelearn-container floating-interface";
                floatingInterface.dataset.lessonId = lessonId;
                floatingInterface.dataset.subjectId = subjectId;
                floatingInterface.dataset.mode = "teacher";
                floatingInterface.style.cssText = "position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); max-width: 1200px; width: 95%; max-height: 90vh; background: white; border-radius: 20px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); z-index: 10000; overflow: auto; padding: 20px;";
                
                document.body.appendChild(floatingInterface);
                if (window.ClNav) window.ClNav.push({ type: "float", lessonId: lessonId, subjectId: subjectId, close: function () { smCloseFloatModal(); } });
                document.body.style.overflow = "hidden";
                
                if (window.ChameFlow && window.ChameFlow.state) {
                    window.ChameFlow.state.lessonId = parseInt(lessonId);
                    window.ChameFlow.state.subjectId = parseInt(subjectId);
                    window.ChameFlow.state.editModeActive = true;
                }
                window.ChameFlow.init(floatingInterface);
                setTimeout(function() {
                    if (window.ChameFlow && typeof window.ChameFlow.activateEditMode === "function") {
                        window.ChameFlow.activateEditMode(true);
                    }
                }, 500);
            } else if (mode === "student" || mode === "preview") {
                if (!window.ChameLearnStudent || typeof window.ChameLearnStudent.loadLesson !== "function") {
                    alert("' . esc_js(__('Error: Student interface not available. Please refresh the page.', 'chameflow-ai')) . '");
                    return;
                }
                window.ChameLearnStudent.loadLesson(lessonId, subjectId);
            }
        }
        
        function smCloseFloatModal() {
            var floatingInterface = document.getElementById("chamelearn-floating-interface");
            if (floatingInterface) floatingInterface.remove();
            var studentInterface = document.querySelector(".chamelearn-student-interface");
            if (studentInterface) studentInterface.remove();
            document.body.style.overflow = "";
        }
        
        document.querySelectorAll(".sm-filter-chip").forEach(function(chip) {
            chip.addEventListener("click", function() {
                document.querySelectorAll(".sm-filter-chip").forEach(function(c) { c.classList.remove("active"); });
                this.classList.add("active");
                var categoryId = this.getAttribute("data-category");
                var cards = document.querySelectorAll(".sm-subject-card");
                cards.forEach(function(card) {
                    if (categoryId === "all") { card.style.display = ""; }
                    else {
                        var cardCategories = card.getAttribute("data-category") || "";
                        card.style.display = (cardCategories.indexOf(categoryId) !== -1) ? "" : "none";
                    }
                });
            });
        });
        
        document.addEventListener("click", function(e) {
            var viewLessonsBtn = e.target.closest(".sm-view-subject-lessons");
            if (viewLessonsBtn) {
                e.preventDefault(); e.stopPropagation();
                var subjectId = viewLessonsBtn.getAttribute("data-subject-id");
                var subjectName = viewLessonsBtn.getAttribute("data-subject-name");
                var modal = document.getElementById("smStudentLessonsModal");
                var content = document.getElementById("smStudentLessonsContent");
                var title = document.getElementById("smStudentLessonsTitle");
                if (!modal || !content || !title) { alert("' . esc_js(__('Error loading modal', 'chameflow-ai')) . '"); return; }
                title.innerHTML = \'<i class="fa-solid fa-book"></i> \' + subjectName;
                content.innerHTML = \'<p class="sm-empty"><i class="fa-solid fa-spinner fa-spin"></i> ' . esc_js(__('Loading lessons...', 'chameflow-ai')) . '</p>\';
                modal.style.display = "flex";
                if (window.ClNav) window.ClNav.push({ type: "smStudentLessonsModal", subjectId: subjectId, subjectName: subjectName, close: function () { var m = document.getElementById("smStudentLessonsModal"); if (m) m.style.display = "none"; }, reopen: function () { var m = document.getElementById("smStudentLessonsModal"); if (m) m.style.display = "flex"; } });
                fetch(ChameLearn_AJAX_URL + "?action=chamelearn_get_student_subject_lessons&subject_id=" + subjectId + "&nonce=" + ChameLearn_NONCE)
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    content.innerHTML = data.success ? data.data.html : \'<p class="sm-empty">❌ \' + (data.data.message || "' . esc_js(__('Failed to load', 'chameflow-ai')) . '") + \'</p>\';
                })
                .catch(function() { content.innerHTML = \'<p class="sm-empty">❌ ' . esc_js(__('Connection error', 'chameflow-ai')) . '</p>\'; });
                return;
            }
            
            // Any lesson button inside the student lessons modal opens the lesson player,
            // including ones rendered without the .chamelearn-lesson-start-btn class.
            var anyStartBtn = e.target.closest("#smStudentLessonsModal [data-lesson-id][data-subject-id]");
            if (anyStartBtn) {
                e.preventDefault(); e.stopPropagation();
                smCloseModal("smStudentLessonsModal");
                smOpenLessonFloat(anyStartBtn.getAttribute("data-lesson-id"), anyStartBtn.getAttribute("data-subject-id"), "student");
                return;
            }
            
            var startLessonBtn = e.target.closest(".chamelearn-lesson-start-btn");
            if (startLessonBtn) {
                e.preventDefault(); e.stopPropagation();
                smCloseModal("smStudentLessonsModal");
                smOpenLessonFloat(startLessonBtn.getAttribute("data-lesson-id"), startLessonBtn.getAttribute("data-subject-id"), "student");
                return;
            }
            
            var previewBtn = e.target.closest(".sm-preview-lesson");
            if (previewBtn) {
                e.preventDefault(); e.stopPropagation();
                smOpenLessonFloat(previewBtn.getAttribute("data-lesson-id"), previewBtn.getAttribute("data-subject-id"), "preview");
                return;
            }
            
            var editBtn = e.target.closest(".sm-open-lesson-float");
            if (editBtn) {
                e.preventDefault(); e.stopPropagation();
                smOpenLessonFloat(editBtn.getAttribute("data-lesson-id"), editBtn.getAttribute("data-subject-id"), editBtn.getAttribute("data-mode") || "teacher");
                return;
            }
        }, true);
        
        window.addEventListener("click", function(event) {
            if (event.target.classList.contains("chamelearn-modal")) {
                if (window.ClNav) window.ClNav.requestClose(event.target.id);
                else event.target.style.display = "none";
            }
        });
        
        document.addEventListener("keydown", function(e) {
            if (e.key === "Escape") {
                document.querySelectorAll(".chamelearn-modal").forEach(function(m) { m.style.display = "none"; });
                smCloseFloatModal();
                if (window.ClNav) window.ClNav.closeAll();
            }
        });
        
        function smFetchStudentProgress(lessonId, subjectId, callback) {
            var url = ChameLearn_AJAX_URL + "?action=chamelearn_get_student_progress&nonce=" + ChameLearn_NONCE;
            if (lessonId) url += "&lesson_id=" + lessonId;
            if (subjectId) url += "&subject_id=" + subjectId;
            fetch(url).then(function(r) { return r.json(); }).then(function(data) {
                if (data.success && callback) callback(data.data);
            }).catch(function(err) { console.error("[ChameFlow AI] Progress fetch error:", err); });
        }
        
        function smUpdateProgressBar(element, percentage, color) {
            if (!element) return;
            var fill = element.querySelector(".sm-progress-fill");
            if (fill) {
                fill.style.width = Math.min(100, Math.max(0, percentage)) + "%";
                if (color) fill.style.background = color;
            }
        }
        ';
    }
}