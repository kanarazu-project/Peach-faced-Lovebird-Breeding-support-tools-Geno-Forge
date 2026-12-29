/**
 * Agapornis Geno-Forge v7.0
 * 個体データベース管理（localStorage）
 *
 * v7.0 変更点:
 * - 72羽の新デモデータ（3血族 × 24羽）
 *   - Family A: INO/Opaline/Cinnamon/Pied/Violet系（完全な遺伝型あり）
 *   - Family B: Dilute/Fallow/Edged/Orangeface/Pale Headed系（完全な遺伝型あり）
 *   - Family C: Family Inference用（遺伝型なし、推論対象）
 * - Family A/B間の交配で近親婚を回避可能
 * - Family Cは表現型と血統のみ → Family Inferenceで遺伝型を推論
 * - 全個体にv7.0 Z_linkedハプロタイプ形式を適用（Family C除く）
 * - 全世代に血統情報（pedigree）を完備（近親交配リスク検証用）
 * - i18n対応強化（デモデータ、エラーメッセージ）
 *
 * 記録の読み方（座位の遺伝子型・羽色の名前・外部のファイルの記録の受け入れ）は genetics.php の BirdRecord にある。
 * ここは記録を infer.php の records に送り、返った読みを覚えて表示に渡し、返った記録を保存するだけ
 */

/** 個体の呼び名（名前とコード）。同じ名前の個体を見分けられるようにする */
/** 選ぶ欄で、繁殖に使えない個体に付ける印（休ませている・譲った・死んだ） */
const statusTag = b => (BirdDB.isAway(b) ? ` [${uiText('status_' + b.status)}]` : '');
const birdTag = b => (b.code ? `${b.name || ''} (${b.code})`.trim() : b.name || b.id);

const BirdDB = {
    STORAGE_KEY_USER: 'genoforge_birds_user',
    STORAGE_KEY_DEMO: 'genoforge_birds_demo',
    MODE_KEY: 'genoforge_mode',
    // 7.3.16: デモの羽色を遺伝子型から導き、家系推定の練習用の個体に「全座位不明」を持たせた。版を上げて、保存済みのデモを作り直す
    VERSION: '8.1',
    
    OLDEST_BIRTH: '1950-01-01',   // これより前の生年月日は、年の打ち間違いとして断る

    _currentMode: 'user',
    _initialized: false,

    get STORAGE_KEY() {
        return this._currentMode === 'demo' ? this.STORAGE_KEY_DEMO : this.STORAGE_KEY_USER;
    },

    // ========================================
    // モード管理
    // ========================================

    getMode() {
        return this._currentMode;
    },

    async setMode(mode) {
        if (mode !== 'demo' && mode !== 'user') {
            console.error('Invalid mode:', mode);
            return;
        }

        if (mode === this._currentMode) return;   // いまのモードをもう一度押した: 結果や作業を消さない
        // モードの正本は、ここ（_currentMode）だけ。モードごとの作業を持つ画面は、替わる前に控え（leave）、替わったあとに開く（enter）
        this._modeListeners.forEach(l => l.leave());
        this._currentMode = mode;
        this._rememberMode(mode);
        this.updateModeUI();
        this._modeListeners.forEach(l => l.enter());
        this._announce();
        if (this.brokenKeys.length && typeof warnBroken === 'function') warnBroken();   // 替えた先の保存データが読めなかった
        if (!this._needsServer()) return;
        // デモの作成を待つ。待つ間に別のモードへ替わったら、そちらに任せる
        await (this.ready = this._prepare());
        if (this._currentMode === mode && typeof recordsRead === 'function') recordsRead(true);
    },
    _modeListeners: [],
    onMode(listener) { this._modeListeners.push(listener); },

    updateModeUI() {
        const demoBtn = document.getElementById('modeBtnDemo');
        const userBtn = document.getElementById('modeBtnUser');
        
        const reset = document.getElementById('demoReset');
        if (reset) reset.hidden = this._currentMode !== 'demo';
        if (demoBtn && userBtn) {
            demoBtn.setAttribute('aria-pressed', String(this._currentMode === 'demo'));
            userBtn.setAttribute('aria-pressed', String(this._currentMode !== 'demo'));
            if (this._currentMode === 'demo') {
                demoBtn.classList.add('active');
                userBtn.classList.remove('active');
            } else {
                demoBtn.classList.remove('active');
                userBtn.classList.add('active');
            }
        }
    },

    /** 選んだモードを残す。このタブの選択（sessionStorage）を優先して読む: 別のタブで切り替えても、再読み込みでこのタブのモードが替わらない */
    _rememberMode(mode) {
        try { sessionStorage.setItem(this.MODE_KEY, mode); localStorage.setItem(this.MODE_KEY, mode); } catch (e) { console.warn('[BirdDB] mode not kept:', e.message); }
    },
    _savedMode() {
        try { return sessionStorage.getItem(this.MODE_KEY) || localStorage.getItem(this.MODE_KEY); } catch (e) { return null; }
    },

    /** このブラウザに書き込めるか（保存の禁止・容量の不足）。書けないと、登録しても残らない */
    canStore() {
        try { localStorage.setItem('genoforge_probe', '1'); localStorage.removeItem('genoforge_probe'); return true; } catch (e) { return false; }
    },

    init() {
        const savedMode = this._savedMode();
        if (savedMode === 'demo' || savedMode === 'user') {
            this._currentMode = savedMode;
        }
        // この窓のモードを、この窓の控えに残す。残さないと、別の窓で切り替えたあとの読み込み直しで、この窓まで替わる
        try { sessionStorage.setItem(this.MODE_KEY, this._currentMode); } catch (e) { /* 控えられなくても使える */ }
        this._tellBroken();

        if (!this.load()) {
            this.save({
                version: this._currentMode === 'demo' ? '' : this.VERSION,   // デモは、個体を作り終えたときに版を書く（作れないまま1羽足しても、次に作り直す）
                birds: [],
                breedingResults: [],
                settings: {
                    defaultLineage: '',
                    codePrefix: this._currentMode === 'demo' ? 'DEMO' : 'GF'
                }
            });
        }

        this.ready = this._needsServer() ? this._prepare().then(() => recordsRead(true)) : Promise.resolve();
        this.updateModeUI();
        this._initialized = true;

        console.log('[BirdDB] Initialized, mode:', this._currentMode, ', birds:', this.getAllBirds().length);

        return this;
    },

    /** 壊れていて読み飛ばす記録があれば知らせる（次に保存すると消えるので、黙って減らさない） */
    async _tellBroken() {
        let broken = 0;
        try { broken = JSON.parse(localStorage.getItem(this.STORAGE_KEY)).birds.filter(b => !b || typeof b !== 'object').length; } catch (e) { /* 全体が読めないときは load が知らせる */ }
        if (!broken) return;
        if (document.readyState === 'loading') await new Promise(go => document.addEventListener('DOMContentLoaded', go));
        showToast(uiText('records_broken', { n: broken }), 'error');
    },

    /** デモの個体を、サーバーに聞いて作る必要があるか */
    _needsServer() {
        const data = this.load();
        return this._currentMode === 'demo' && (!data?.birds?.length || data.version !== this.VERSION);
    },

    /**
     * 保存データの用意: デモの個体を作る。開いたときと、モードを切り替えたときに呼ぶ。
     * つながらなければ、知らせて何も変えない（次に開いたときに、もう一度行う）
     */
    async _prepare(quiet = false) {
        if (typeof askServer !== 'function' || document.readyState === 'loading') await new Promise(go => document.addEventListener('DOMContentLoaded', go));
        // 自分で繰り返すとき（quiet）は、作業のじゃまをしないように覆わない
        const cover = quiet ? job => job : whileAsking;
        try { await cover(this.initDemoData()); }
        catch (e) { console.warn('[BirdDB] not prepared:', e.message);
            if (!quiet) showToast(askFailure(e), 'error');
            clearTimeout(this._again);
            this._again = setTimeout(() => this.prepared(true), 15000);   // つながるまで、自分で繰り返す
        }
    },

    /** 保存データの用意ができているか。まだなら、もう一度行う */
    async prepared(quiet = false) {
        if (!this._needsServer()) return true;
        await (this.ready = this._prepare(quiet));
        if (this._needsServer()) return false;
        recordsRead(true);
        return true;
    },

    /** デモの個体。遺伝子型のある個体の羽色は、サーバーが遺伝子型から導く */
    async demoBirds() {
        const demo = this.generateDemoBirds(), derived = demo.filter(b => !b.observed);
        (await this._askRecords(derived.map(bird => ({ do: 'colour', bird })))).forEach((answer, i) => this._take(derived[i], answer));
        return demo;
    },

    /** デモの登録を作り直す。利用者がデモに足した個体（generateId の ID）は、版が変わっても残す */
    async initDemoData() {
        const key = this.STORAGE_KEY_DEMO;
        const isAdded = b => b && /^(demo|bird)_\d{13}_/.test(b.id);
        const demo = await this.demoBirds();
        // 待つ間に足した・直した・消した個体を元に戻さないように、答えが届いてから読む
        const read = () => { try { return JSON.parse(this._read(key)); } catch (e) { return null; } };
        const mine = (read()?.birds || []).filter(isAdded).map(b => this._shape(b));
        this._store(key, { version: this.VERSION, birds: [...demo, ...mine], breedingResults: [], settings: { defaultLineage: '', codePrefix: 'DEMO' } });
    },

    /**
     * v7.0: 24羽の家系図デモデータを生成
     * 曾祖父母8羽 → 祖父母4羽 → 父母2羽 → 子10羽
     * 曾孫の表現型が多様になるよう戦略的に設計
     */
    generateDemoBirds() {
        const birds = [];
        const now = new Date().toISOString();

        // ============================================================
        // v7.0 ヘルパー: 個体生成関数
        // ============================================================
        // 記録の羽色（observed）は、initDemoData が遺伝子型から導いて入れる
        const createBird = (id, name, sex, genotype, pedigree = null, generation = 0, lineage = 'Demo A') => {
            return {
                id: id,
                name: name,
                code: id.toUpperCase().replace('_', ''),
                sex: sex,
                birthDate: `202${generation}-01-01`,
                sire: null,
                dam: null,
                lineage: lineage,
                observed: null,
                genotype: genotype,
                pedigree: pedigree || this.createEmptyPedigree(),
                inbreedingGen: 0,   // 登録していない祖先の世代数を書く欄。デモの祖先は全員登録してあり、近親の世代はサーバーが血統から数える
                notes: `Demo G${generation}`,
                createdAt: now,
                updatedAt: now
            };
        };

        // ssot-data:begin デモ個体（72羽）の記録。表記は scripts/ssot-literal-check が正本と照合する
        // ============================================================
        // G0: 曾祖父母 8羽（4カップル）
        // 子孫の多様性を最大化するよう設計
        // ============================================================

        // Couple 1: George × Helen (INO導入)
        // George: Green /aq /ino - アクアとINO潜性保有
        const george = createBird('g0_m1', 'George', 'male', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: 'ino', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0);

        // Helen: Lutino - INO発現メス
        const helen = createBird('g0_f1', 'Helen', 'female', {
            parblue: '++', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: 'ino', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: '+' }
            }
        }, null, 0);

        // Couple 2: Ivan × Julia (ターコイズ・オパーリン導入)
        // Ivan: Turquoise /op - ターコイズ+オパーリン潜性
        const ivan = createBird('g0_m2', 'Ivan', 'male', {
            parblue: 'tqtq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'tq' }
            }
        }, null, 0);

        // Julia: Opaline Aqua - オパーリン発現+アクア（パイド潜性。Beth → Eric を経て Wendy で発現）
        const julia = createBird('g0_f2', 'Julia', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0);

        // Couple 3: Kevin × Laura (シナモン・ダーク導入)
        // Kevin: Aqua Dark /cin - ダーク因子+シナモン潜性
        const kevin = createBird('g0_m3', 'Kevin', 'male', {
            parblue: 'aqaq', dark: 'Dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: 'cin', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0);

        // Laura: Cinnamon Green - シナモン発現
        const laura = createBird('g0_f3', 'Laura', 'female', {
            parblue: '++', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: 'cin', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: '+' }
            }
        }, null, 0);

        // Couple 4: Martin × Nancy (パイド・バイオレット導入)
        // Martin: Seagreen Pied - シーグリーン+パイド
        const martin = createBird('g0_m4', 'Martin', 'male', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: 'pipi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0);

        // Nancy: Violet Aqua - バイオレット因子
        const nancy = createBird('g0_f4', 'Nancy', 'female', {
            parblue: 'aqaq', dark: 'Dd', violet: 'Vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0);

        // G0を追加
        birds.push(george, helen, ivan, julia, kevin, laura, martin, nancy);

        // ============================================================
        // G1: 祖父母 4羽（2カップル）
        // ============================================================

        // Adam: George × Helen の息子 → Aqua /ino (INO潜性保有オス)
        const adam = createBird('g1_m1', 'Adam', 'male', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: 'ino', opaline: '+' },  // Helen由来
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }     // George由来(野生型側)
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'g0_m1', dam: 'g0_f1'
        }, 1);

        // Beth: Ivan × Julia の娘 → Opaline Seagreen /pied
        const beth = createBird('g1_f1', 'Beth', 'female', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },  // Ivan由来
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'g0_m2', dam: 'g0_f2'
        }, 1);

        // Chris: Kevin × Laura の息子 → Cinnamon Aqua /dark
        const chris = createBird('g1_m2', 'Chris', 'male', {
            parblue: '+aq', dark: 'Dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: 'cin', ino: '+', opaline: '+' },  // Laura由来
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }     // Kevin野生型側
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'aq' },
                chr2: { dark: 'd', parblue: '+' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'g0_m3', dam: 'g0_f3'
        }, 1);

        // Diana: Martin × Nancy の娘 → Seagreen /pied /violet
        const diana = createBird('g1_f2', 'Diana', 'female', {
            parblue: 'tqaq', dark: 'Dd', violet: 'Vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'D', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'g0_m4', dam: 'g0_f4'
        }, 1);

        // G1を追加
        birds.push(adam, beth, chris, diana);

        // ============================================================
        // G2: 父母 2羽（1カップル）
        // ============================================================

        // Eric: Adam × Beth の息子 → Seagreen /ino /op /pied
        const eric = createBird('g2_m1', 'Eric', 'male', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },   // Beth由来
                Z2: { cinnamon: '+', ino: 'ino', opaline: '+' }   // Adam由来(INO側)
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'g1_m1', dam: 'g1_f1',
            sire_sire: 'g0_m1', sire_dam: 'g0_f1',
            dam_sire: 'g0_m2', dam_dam: 'g0_f2'
        }, 2);

        // Fiona: Chris × Diana の娘 → Cinnamon Seagreen /dark /pied /violet
        const fiona = createBird('g2_f1', 'Fiona', 'female', {
            parblue: 'tqaq', dark: 'Dd', violet: 'Vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: 'cin', ino: '+', opaline: '+' },  // Chris由来
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'g1_m2', dam: 'g1_f2',
            sire_sire: 'g0_m3', sire_dam: 'g0_f3',
            dam_sire: 'g0_m4', dam_dam: 'g0_f4'
        }, 2);

        // G2を追加
        birds.push(eric, fiona);

        // ============================================================
        // G3: 子 10羽（多様な表現型）
        // Eric × Fiona から遺伝的に可能な子
        // ============================================================

        const fullPedigree = {
            sire: 'g2_m1', dam: 'g2_f1',
            sire_sire: 'g1_m1', sire_dam: 'g1_f1',
            dam_sire: 'g1_m2', dam_dam: 'g1_f2',
            sire_sire_sire: 'g0_m1', sire_sire_dam: 'g0_f1',
            sire_dam_sire: 'g0_m2', sire_dam_dam: 'g0_f2',
            dam_sire_sire: 'g0_m3', dam_sire_dam: 'g0_f3',
            dam_dam_sire: 'g0_m4', dam_dam_dam: 'g0_f4'
        };

        // Child 1: Oscar ♂ Opaline Cinnamon Seagreen (op+cin)
        const oscar = createBird('g3_01', 'Oscar', 'male', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: { cinnamon: 'cin', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree, 3);

        // Child 2: Penny ♀ Creamino Seagreen (ino発現)
        const penny = createBird('g3_02', 'Penny', 'female', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: 'ino', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree, 3);

        // Child 3: Quinn ♂ Seagreen Dark /cin /ino /op
        const quinn = createBird('g3_03', 'Quinn', 'male', {
            parblue: 'tqaq', dark: 'Dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: { cinnamon: 'cin', ino: 'ino', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree, 3);

        // Child 4: Rose ♀ Opaline Turquoise
        const rose = createBird('g3_04', 'Rose', 'female', {
            parblue: 'tqtq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'tq' }
            }
        }, fullPedigree, 3);

        // Child 5: Sam ♂ Cinnamon Aqua /op /ino
        const sam = createBird('g3_05', 'Sam', 'male', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: 'cin', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: 'ino', opaline: 'op' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree, 3);

        // Child 6: Tara ♀ Opaline Seagreen Dark（父 Eric の Z は op か ino。シナモンの娘は生まれない）
        const tara = createBird('g3_06', 'Tara', 'female', {
            parblue: 'tqaq', dark: 'Dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree, 3);

        // Child 7: Uma ♀ Violet Seagreen
        const uma = createBird('g3_07', 'Uma', 'female', {
            parblue: 'tqaq', dark: 'Dd', violet: 'Vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree, 3);

        // Child 8: Victor ♂ Opaline Aqua /cin /ino
        const victor = createBird('g3_08', 'Victor', 'male', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: { cinnamon: 'cin', ino: 'ino', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree, 3);

        // Child 9: Wendy ♀ Pied Seagreen (pied発現)
        const wendy = createBird('g3_09', 'Wendy', 'female', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: 'pipi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree, 3);

        // Child 10: Xavier ♂ Turquoise /cin /ino /op /pied
        const xavier = createBird('g3_10', 'Xavier', 'male', {
            parblue: 'tqtq', dark: 'dd', violet: 'vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: 'ino', opaline: '+' },
                Z2: { cinnamon: 'cin', ino: '+', opaline: 'op' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'tq' }
            }
        }, fullPedigree, 3);

        // G3を追加
        birds.push(oscar, penny, quinn, rose, sam, tara, uma, victor, wendy, xavier);

        // ============================================================
        // FAMILY B: 独立血族（Dilute/Fallow/Edged系）
        // Family Aとは血縁関係なし - 近親婚を避けた交配が可能
        // ============================================================

        // ============================================================
        // Family B - G0: 曾祖父母 8羽（4カップル）
        // ============================================================

        // Couple 1: Aaron × Bella (Dilute導入)
        // Aaron: Dilute Green /aq - ダイリュート+アクア潜性（ブロンズファロー潜性。Ian → Mike を経て Kate で発現）
        const aaron = createBird('b0_m1', 'Aaron', 'male', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: 'dildil',
            fallow_pale: '++', fallow_bronze: '+flb',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0, 'Demo B');

        // Bella: Dilute Aqua - ダイリュートアクア
        const bella = createBird('b0_f1', 'Bella', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: 'dildil',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0, 'Demo B');

        // Couple 2: Carl × Daisy (Fallow Pale導入)
        // Carl: Fallow Pale Green /aq - フォローペール+アクア潜性
        const carl = createBird('b0_m2', 'Carl', 'male', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: 'flpflp', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0, 'Demo B');

        // Daisy: Fallow Pale Turquoise - フォローペールターコイズ
        const daisy = createBird('b0_f2', 'Daisy', 'female', {
            parblue: 'tqtq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: 'flpflp', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'tq' }
            }
        }, null, 0, 'Demo B');

        // Couple 3: Edward × Flora (Edged + Bronze Fallow導入)
        // Edward: Edged Green /aq /fallow_bronze - エッジド+ブロンズフォロー潜性
        const edward = createBird('b0_m3', 'Edward', 'male', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '+flb',
            edged: 'EdEd', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0, 'Demo B');

        // Flora: Edged Aqua - エッジドアクア
        const flora = createBird('b0_f3', 'Flora', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '+flb',
            edged: 'EdEd', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0, 'Demo B');

        // Couple 4: Gary × Holly (Orangeface + Pale Headed導入)
        // Gary: Orangeface Green /aq /pale_headed - オレンジフェイス+ペールヘッド潜性
        const gary = createBird('b0_m4', 'Gary', 'male', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: 'ofof', pale_headed: '+ph',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0, 'Demo B');

        // Holly: Pale Headed Aqua - ペールヘッドアクア
        const holly = createBird('b0_f4', 'Holly', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '+of', pale_headed: 'phph',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, null, 0, 'Demo B');

        // Family B G0を追加
        birds.push(aaron, bella, carl, daisy, edward, flora, gary, holly);

        // ============================================================
        // Family B - G1: 祖父母 4羽（2カップル）
        // ============================================================

        // Ian: Aaron × Bella の息子 → Dilute Aqua
        const ian = createBird('b1_m1', 'Ian', 'male', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: 'dildil',
            fallow_pale: '++', fallow_bronze: '+flb',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'b0_m1', dam: 'b0_f1'
        }, 1, 'Demo B');

        // Jane: Carl × Daisy の娘 → Fallow Seagreen
        const jane = createBird('b1_f1', 'Jane', 'female', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: 'flpflp', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'b0_m2', dam: 'b0_f2'
        }, 1, 'Demo B');

        // Kyle: Edward × Flora の息子 → Edged Aqua /fallow_bronze
        const kyle = createBird('b1_m2', 'Kyle', 'male', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '+flb',
            edged: 'EdEd', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'b0_m3', dam: 'b0_f3'
        }, 1, 'Demo B');

        // Lisa: Gary × Holly の娘 → Orangeface Pale Headed Aqua
        const lisa = createBird('b1_f2', 'Lisa', 'female', {
            parblue: '+aq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '+of', pale_headed: '+ph',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: '+' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'b0_m4', dam: 'b0_f4'
        }, 1, 'Demo B');

        // Family B G1を追加
        birds.push(ian, jane, kyle, lisa);

        // ============================================================
        // Family B - G2: 父母 2羽（1カップル）
        // ============================================================

        // Mike: Ian × Jane の息子 → Dilute Fallow Seagreen
        const mike = createBird('b2_m1', 'Mike', 'male', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '+flb',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'b1_m1', dam: 'b1_f1',
            sire_sire: 'b0_m1', sire_dam: 'b0_f1',
            dam_sire: 'b0_m2', dam_dam: 'b0_f2'
        }, 2, 'Demo B');

        // Nina: Kyle × Lisa の娘 → Edged Aqua /orangeface /pale_headed
        const nina = createBird('b2_f1', 'Nina', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '+flb',
            edged: 'Ed+', orangeface: '+of', pale_headed: '+ph',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            ...this.createEmptyPedigree(),
            sire: 'b1_m2', dam: 'b1_f2',
            sire_sire: 'b0_m3', sire_dam: 'b0_f3',
            dam_sire: 'b0_m4', dam_dam: 'b0_f4'
        }, 2, 'Demo B');

        // Family B G2を追加
        birds.push(mike, nina);

        // ============================================================
        // Family B - G3: 子 10羽（多様な表現型）
        // Mike × Nina から遺伝的に可能な子
        // ============================================================

        const fullPedigreeB = {
            sire: 'b2_m1', dam: 'b2_f1',
            sire_sire: 'b1_m1', sire_dam: 'b1_f1',
            dam_sire: 'b1_m2', dam_dam: 'b1_f2',
            sire_sire_sire: 'b0_m1', sire_sire_dam: 'b0_f1',
            sire_dam_sire: 'b0_m2', sire_dam_dam: 'b0_f2',
            dam_sire_sire: 'b0_m3', dam_sire_dam: 'b0_f3',
            dam_dam_sire: 'b0_m4', dam_dam_dam: 'b0_f4'
        };

        // Child 1: Andy ♂ Dilute Seagreen /fallow /edged
        const andy = createBird('b3_01', 'Andy', 'male', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '++',
            edged: 'Ed+', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 2: Bonnie ♀ Fallow Aqua /dilute
        const bonnie = createBird('b3_02', 'Bonnie', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 3: Cody ♂ Edged Seagreen /dilute /fallow
        const cody = createBird('b3_03', 'Cody', 'male', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '+flb',
            edged: 'Ed+', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 4: Dawn ♀ Dilute Aqua /fallow /edged
        const dawn = createBird('b3_04', 'Dawn', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '+flb',
            edged: 'Ed+', orangeface: '+of', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 5: Ethan ♂ Seagreen /dilute /fallow /edged /orangeface
        const ethan = createBird('b3_05', 'Ethan', 'male', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '+flb',
            edged: 'Ed+', orangeface: '+of', pale_headed: '+ph',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 6: Grace ♀ Orangeface Aqua /dilute /fallow
        const grace = createBird('b3_06', 'Grace', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '++',
            edged: '++', orangeface: '+of', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 7: Henry ♂ Seagreen（母 Nina は aqaq なので、ターコイズの子は生まれない） /dilute /fallow /edged
        const henry = createBird('b3_07', 'Henry', 'male', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '++',
            edged: 'Ed+', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 8: Iris ♀ Pale Headed Seagreen /dilute /fallow
        const iris = createBird('b3_08', 'Iris', 'female', {
            parblue: 'tqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '+ph',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 9: Jake ♂ Aqua /dilute /fallow /edged /pale_headed
        const jake = createBird('b3_09', 'Jake', 'male', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '+flp', fallow_bronze: '+flb',
            edged: 'Ed+', orangeface: '++', pale_headed: '+ph',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Child 10: Kate ♀ Bronze Fallow Aqua /dilute /edged
        const kate = createBird('b3_10', 'Kate', 'female', {
            parblue: 'aqaq', dark: 'dd', violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '+dil',
            fallow_pale: '++', fallow_bronze: 'flbflb',
            edged: 'Ed+', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigreeB, 3, 'Demo B');

        // Family B G3を追加
        birds.push(andy, bonnie, cody, dawn, ethan, grace, henry, iris, jake, kate);

        // ============================================================
        // FAMILY C: Family Inference デモ用血族
        // 遺伝型は「空」- 表現型と血統情報から推論する練習用
        // ============================================================
        //
        // 【整合性担保のための内部設計メモ】
        // この24羽は以下の遺伝型から生成されたが、リリース時は遺伝型を削除する
        //
        // G0 (曽祖父母) - 真の遺伝型:
        // Couple 1: Leo × Maria (Z連鎖cis/trans相推論用)
        //   Leo: Green ♂ - Z1:{cin:'cin',ino:'ino'} cis, Z2:{+,+} → /cin-ino(cis)
        //   Maria: Lutino ♀ - Z1:{ino:'ino'}
        //
        // Couple 2: Nathan × Olive (Opaline + Parblue推論用)
        //   Nathan: Opaline Green ♂ - Z1:{op:'op'}, parblue:'+tq' → /op /tq
        //   Olive: Aqua ♀ - parblue:'aqaq'
        //
        // Couple 3: Peter × Rita (Dark-Parblue連鎖推論用)
        //   Peter: Aqua SF Dark ♂ - autosomal_1:{D-aq, d-aq}
        //   Rita: Turquoise SF Dark ♀ - autosomal_1:{D-tq, d-tq}
        //
        // Couple 4: Simon × Tina (複合形質推論用)
        //   Simon: Cinnamon Green ♂ - Z1:{cin:'cin'}, parblue:'+aq', violet:'Vv'
        //   Tina: Violet Aqua ♀ - parblue:'aqaq', dark:'Dd', violet:'Vv'
        // ============================================================

        // Family C用ヘルパー: 遺伝型なし（推論用）で個体生成
        const createInferenceBird = (id, name, sex, colorKey, pedigree = null, generation = 0) => {
            const colorDef = (typeof COLOR_MASTER !== 'undefined' && COLOR_MASTER[colorKey]) || {};
            const eyeColor = colorDef.eye || 'black';
            // 濃さ欄は色の定義のダークから（GENOTYPE_DATA.darknessByDark）。以前は名前の文字列から推し量り、
            // バイオレットの色（ダークなし）をダーク1因子にしていた
            // 全座位が不明の個体なので、濃さ欄は申告なし（'none'）。以前は色の定義のダークから sf / df を書き、申告として読まれていた
            const darkness = 'none';
            // 遺伝子型は家系推定で推論する。全座位を「不明」として記録する（以前は空の記録で、交配計算が「入力どおりの記録」
            // として全座位を野生型で計算していた: ルチノーがグリーンになる）
            const unknownAll = { [(GenoData.data() || {}).recordUnknownLoci]: Object.keys((GenoData.data() || {}).loci || {}) };

            return {
                id: id,
                name: name,
                code: id.toUpperCase().replace('_', ''),
                sex: sex,
                birthDate: `202${generation}-01-01`,
                sire: null,
                dam: null,
                lineage: 'Demo C',
                observed: {
                    baseColor: colorKey,
                    eyeColor: eyeColor,
                    darkness: darkness
                },
                genotype: unknownAll,  // 全座位が不明 - Family Inference で推論する
                pedigree: pedigree || this.createEmptyPedigree(),
                notes: `Demo G${generation} - For Inference`,
                createdAt: now,
                updatedAt: now
            };
        };

        // ============================================================
        // Family C - G0: 曾祖父母 8羽（4カップル）
        // ============================================================

        // Couple 1: Leo × Maria (Z連鎖cis相推論)
        const leo = createInferenceBird('c0_m1', 'Leo', 'male', 'green', null, 0);
        const maria = createInferenceBird('c0_f1', 'Maria', 'female', 'lutino', null, 0);

        // Couple 2: Nathan × Olive (Opaline + Parblue推論)
        const nathan = createInferenceBird('c0_m2', 'Nathan', 'male', 'opaline_green', null, 0);
        const olive = createInferenceBird('c0_f2', 'Olive', 'female', 'aqua', null, 0);

        // Couple 3: Peter × Rita (Dark-Parblue連鎖推論)
        const peter = createInferenceBird('c0_m3', 'Peter', 'male', 'aqua_dark', null, 0);
        const rita = createInferenceBird('c0_f3', 'Rita', 'female', 'turquoise_dark', null, 0);

        // Couple 4: Simon × Tina (複合形質推論)
        const simon = createInferenceBird('c0_m4', 'Simon', 'male', 'cinnamon_green', null, 0);
        const tina = createInferenceBird('c0_f4', 'Tina', 'female', 'violet_aqua', null, 0);

        birds.push(leo, maria, nathan, olive, peter, rita, simon, tina);

        // ============================================================
        // Family C - G1: 祖父母 4羽（2カップル）
        // ============================================================

        // Warren: Leo × Maria の息子 → Lutino /cin (Z1からcin-ino cis継承)
        // 【推論ポイント】表現型はLutinoだが、子孫にCinnamonが出れば/cinが推論できる
        const warren = createInferenceBird('c1_m1', 'Warren', 'male', 'lutino', {
            ...this.createEmptyPedigree(),
            sire: 'c0_m1', dam: 'c0_f1'
        }, 1);

        // Yolanda: Nathan × Olive の娘 → Opaline Seagreen
        // 【推論ポイント】父がOpaline Green/tqなら、tqを継承+母のaqでSeagreen
        const yolanda = createInferenceBird('c1_f1', 'Yolanda', 'female', 'opaline_seagreen', {
            ...this.createEmptyPedigree(),
            sire: 'c0_m2', dam: 'c0_f2'
        }, 1);

        // Zeke: Peter × Rita の息子 → Seagreen SF Dark
        // 【推論ポイント】Dark-Parblue連鎖から、どの染色体を継承したか推論
        const zeke = createInferenceBird('c1_m2', 'Zeke', 'male', 'seagreen_dark', {
            ...this.createEmptyPedigree(),
            sire: 'c0_m3', dam: 'c0_f3'
        }, 1);

        // Abby: Simon × Tina の娘 → Cinnamon Aqua (Violetはモディファイア)
        // 【推論ポイント】複合形質の推論（cin + aqua）
        const abby = createInferenceBird('c1_f2', 'Abby', 'female', 'cinnamon_aqua', {
            ...this.createEmptyPedigree(),
            sire: 'c0_m4', dam: 'c0_f4'
        }, 1);

        birds.push(warren, yolanda, zeke, abby);

        // ============================================================
        // Family C - G2: 父母 2羽（1カップル）
        // ============================================================

        // Blake: Warren × Yolanda の息子 → Green (多数のスプリット保有)
        // 【推論ポイント】表現型はGreenだが、子孫の表現型から/cin /ino /op /tqを推論
        const blake = createInferenceBird('c2_m1', 'Blake', 'male', 'green', {
            ...this.createEmptyPedigree(),
            sire: 'c1_m1', dam: 'c1_f1',
            sire_sire: 'c0_m1', sire_dam: 'c0_f1',
            dam_sire: 'c0_m2', dam_dam: 'c0_f2'
        }, 2);

        // Carmen: Zeke × Abby の娘 → Seagreen SF Dark
        // 【推論ポイント】Violet不発現なのでvvか、Darkなしか推論
        const carmen = createInferenceBird('c2_f1', 'Carmen', 'female', 'seagreen_dark', {
            ...this.createEmptyPedigree(),
            sire: 'c1_m2', dam: 'c1_f2',
            sire_sire: 'c0_m3', sire_dam: 'c0_f3',
            dam_sire: 'c0_m4', dam_dam: 'c0_f4'
        }, 2);

        birds.push(blake, carmen);

        // ============================================================
        // Family C - G3: 子 10羽（多様な表現型）
        // Blake × Carmen から遺伝的に可能な子
        // ============================================================

        const fullPedigreeC = {
            sire: 'c2_m1', dam: 'c2_f1',
            sire_sire: 'c1_m1', sire_dam: 'c1_f1',
            dam_sire: 'c1_m2', dam_dam: 'c1_f2',
            sire_sire_sire: 'c0_m1', sire_sire_dam: 'c0_f1',
            sire_dam_sire: 'c0_m2', sire_dam_dam: 'c0_f2',
            dam_sire_sire: 'c0_m3', dam_sire_dam: 'c0_f3',
            dam_dam_sire: 'c0_m4', dam_dam_dam: 'c0_f4'
        };

        // Child 1: Derek ♂ → Dark Green (SF Dark)
        // 【推論】表現型Dark Greenだが、血統から/cin /ino等が推論可能
        const derek = createInferenceBird('c3_01', 'Derek', 'male', 'darkgreen', fullPedigreeC, 3);

        // Child 2: Ellie ♀ → Lutino
        // 【推論】ino発現メス。父Blakeの/inoが証明される
        const ellie = createInferenceBird('c3_02', 'Ellie', 'female', 'lutino', fullPedigreeC, 3);

        // Child 3: Felix ♂ → Seagreen SF Dark
        // 【推論】parblueがtqaq、darkがDd
        const felix = createInferenceBird('c3_03', 'Felix', 'male', 'seagreen_dark', fullPedigreeC, 3);

        // Child 4: Gia ♀ → Opaline Seagreen SF Dark
        // 【推論】父Blakeの/opが証明される
        const gia = createInferenceBird('c3_04', 'Gia', 'female', 'opaline_seagreen_dark', fullPedigreeC, 3);

        // Child 5: Harvey ♂ → Turquoise
        // 【推論】parblue=tqtq、父からtq、母からtq(seagreenのtq側)
        const harvey_c = createInferenceBird('c3_05', 'Harvey', 'male', 'turquoise', fullPedigreeC, 3);

        // Child 6: Ivy ♀ → Creamino Seagreen
        // 【推論】ino発現 + seagreen。父の/ino + 両親のparblue
        const ivy_c = createInferenceBird('c3_06', 'Ivy', 'female', 'creamino_seagreen', fullPedigreeC, 3);

        // Child 7: Jordan ♂ → Green
        // 【推論】野生型表現だが、多数のスプリット保有
        const jordan = createInferenceBird('c3_07', 'Jordan', 'male', 'green', fullPedigreeC, 3);

        // Child 8: Kira ♀ → Opaline Turquoise
        // 【推論】opaline発現 + turquoise
        const kira = createInferenceBird('c3_08', 'Kira', 'female', 'opaline_turquoise', fullPedigreeC, 3);

        // Child 9: Liam ♂ → Seagreen
        // 【推論】parblue=tqaq、darkなし
        const liam = createInferenceBird('c3_09', 'Liam', 'male', 'seagreen', fullPedigreeC, 3);

        // Child 10: Nadia ♀ → Pure White (Turquoise + INO)
        // 【推論】ino発現 + turquoise = pure_white
        const nadia = createInferenceBird('c3_10', 'Nadia', 'female', 'pure_white', fullPedigreeC, 3);

        birds.push(derek, ellie, felix, gia, harvey_c, ivy_c, jordan, kira, liam, nadia);
        // ssot-data:end

        return birds;
    },

    /**
     * v7.0: デモ家系図をFamilyMap形式で取得
     * 72羽の家系図データを返す（3血族 × 24羽）
     * @param {string} family - 'A', 'B', または 'C'（デフォルト: 'A'）
     */
    /**
     * v7.3.22: lineageフィルタベースでデモ家系図を取得
     * pedigreeデータを辿って自動配置
     */
    getDemoPedigreeForFamilyMap(family = 'A') {
        const lineageName = `Demo ${family}`;
        const birds = this.getAllBirds();

        // lineageでフィルタ
        const familyBirds = birds.filter(b => b.lineage === lineageName);
        if (familyBirds.length === 0) {
            console.warn(`[BirdDB] No birds found for lineage: ${lineageName}`);
            return null;
        }

        // 子世代（pedigreeにsire/damがある個体のうち、他の個体のpedigreeに参照されていない）
        const offspring = familyBirds.filter(b => {
            // pedigree.sireを持つ = 親がいる
            if (!b.pedigree || !b.pedigree.sire) return false;
            // 他の個体の親として参照されていない
            return !familyBirds.some(other =>
                other.pedigree && (other.pedigree.sire === b.id || other.pedigree.dam === b.id)
            );
        });

        if (offspring.length === 0) {
            console.warn(`[BirdDB] No offspring found in ${lineageName}`);
            return null;
        }

        // 最初の子からpedigreeを辿る
        const firstOffspring = offspring[0];
        return this.autoPopulatePedigree(firstOffspring.id, offspring.map(o => o.id));
    },

    /** 登録の記録 → 家系図に置く個体。羽色は色のキーで持つ（以前は登録時の言語の色名を入れていて、眼の色とダーク因子も落ちた） */
    mapBird(record) {
        const observed = record.observed && Object.keys(record.observed).length ? record.observed
            : typeof record.phenotype === 'string' ? { baseColor: LABEL_TO_KEY[record.phenotype] || record.phenotype } : record.phenotype || {};
        // colourName: 記録に書かれた羽色の名前（独自の名前のことがある）。一覧・血統書と同じ名前を家系図にも出す
        return { colourName: typeof record.phenotype === 'string' ? record.phenotype : '', id: record.id, dbId: record.id, dbUpdated: record.updatedAt || '', name: record.name || '', sex: record.sex, phenotype: observed, genotype: record.genotype || {}, inbreedingGen: record.inbreedingGen || 0, pedigree: record.pedigree || {}, fromDB: true };
    },

    /**
     * v7.3.22: 個体のpedigreeを辿って家系図データを自動構築
     * @param {string} birdId - 起点となる個体ID（子または親）
     * @param {string[]} siblingIds - 同じ親を持つ兄弟のID配列（オプション）
     * @returns {Object} FamilyMap用データ構造
     */
    autoPopulatePedigree(birdId, siblingIds = null) {
        const birds = this.getAllBirds();
        const findBird = (id) => birds.find(b => b.id === id);

        const toBirdData = id => { const bird = findBird(id); return bird ? this.mapBird(bird) : null; };

        const startBird = findBird(birdId);
        if (!startBird) {
            console.warn(`[BirdDB] Bird not found: ${birdId}`);
            return null;
        }

        // 祖先の位置ごとの番号: 本人の血統欄（_pedigreeOf が、登録済みの親の記録と、本人の欄に手で書いた祖先を合わせたもの）
        const at = startBird.pedigree || {};

        // 兄弟姉妹（同じ親を持つ個体）を自動検索
        let offspringIds = siblingIds;
        if (!offspringIds && at.sire && at.dam) {
            offspringIds = birds
                .filter(b => b.pedigree && b.pedigree.sire === at.sire && b.pedigree.dam === at.dam)
                .map(b => b.id);
        }
        if (!offspringIds) {
            offspringIds = [birdId];
        }

        const familyName = startBird.lineage || startBird.name || '';

        return {
            name: familyName,
            savedAt: new Date().toISOString(),
            ...Object.fromEntries(GenoData.ancestors().map(pos => [pos, toBirdData(at[pos])])),
            // 子（兄弟姉妹）
            offspring: offspringIds.map(id => toBirdData(id)).filter(b => b !== null),
        };
    },

    /** 祖先の位置の名前（家系図の欄・血統欄の知らせ） */
    positionName(position) {
        const near = { sire: 'sire', dam: 'dam', sire_sire: 'paternal_gf', sire_dam: 'paternal_gm', dam_sire: 'maternal_gf', dam_dam: 'maternal_gm' }[position];
        if (near) return uiText(near);
        const [side, ...rest] = position.split('_'), far = { sire_sire: 'gf_father', sire_dam: 'gf_mother', dam_sire: 'gm_father', dam_dam: 'gm_mother' }[rest.join('_')];
        return far ? `${uiText(side === 'sire' ? 'paternal_line' : 'maternal_line')} ${uiText(far)}` : position;
    },

    createEmptyPedigree() {
        return Object.fromEntries(GenoData.ancestors().map(pos => [pos, null]));
    },

    /**
     * 祖先の1つ（path は ['sire', 'dam'] のような道筋）。登録済みの個体の親は、その個体の記録が正本なので、毎回そこからたどる。
     * 記録に無いときだけ、手で書いた値を使う。途中の祖先が記録と違えば、書いた値のその先は別の個体のものなので使わない
     */
    _ancestorAt(pedigree, path, byId) {
        const own = pedigree || {};
        if (path.length === 1) return own[path[0]] || null;
        const known = this._recordedAt(own, path, byId), before = path.slice(0, -1), under = own[before.join('_')];   // under: 書いたときの、1つ手前の祖先
        return known || ((!under || this._sameAt(under, this._ancestorAt(own, before, byId), byId)) && own[path.join('_')]) || null;
    },

    /**
     * 同じ位置の祖先の2つの書き方（書いた値と、記録から分かる番号）が同じ鳥か。登録済みの個体を名前・コードで書いたファイルでは、番号と文字が違っても同じ鳥
     * （以前は番号だけを比べ、その先に書いてある祖先を黙って捨てて、近親の組が 0% になった）
     */
    _sameAt(written, id, byId) {
        if (written === id) return true;
        const bird = id && !byId.has(written) && (byId.get(id) || this._gone(this.load(), id));
        return !!bird && this._calls(written, bird);
    },

    /** 書いた祖先（番号か文字）が、記録にある祖先（番号）と同じ鳥か */
    sameAncestor(written, id) { return this._sameAt(written, id, this._byId(this.load()?.birds || [])); },

    /** 書いた文字が、この個体の名前・コード・「名前 (コード)」のどれかか */
    _calls(text, { name, code }) {
        const key = this.nameKey(text);
        return !this.isUnknownName(text) && [name, code, name && code ? birdTag({ name, code }) : ''].some(v => v && this.nameKey(v) === key);
    },

    /** 祖先の1つのうち、登録済みのほかの個体の記録から分かるもの（この個体に手で書いた値は見ない） */
    _recordedAt(pedigree, path, byId) {
        if (path.length === 1) return null;
        const last = path[path.length - 1], nearest = byId.get(this._ancestorAt(pedigree, path.slice(0, -1), byId)), parent = byId.get(pedigree?.[path[0]]);
        return nearest?.pedigree?.[last] || (parent ? this._ancestorAt(parent.pedigree, path.slice(1), byId) : null);
    },

    _byId(birds) { return new Map(birds.map(b => [b.id, b])); },

    /** 血統欄の全部（父母から曾祖父母まで）を、いまの登録から求める */
    _pedigreeOf(pedigree, byId) {
        return Object.fromEntries(Object.keys(this.createEmptyPedigree()).map(k => [k, this._ancestorAt(pedigree, k.split('_'), byId)]));
    },

    /** 血統欄のうち、登録済みのほかの個体の記録から分かる祖先だけ（登録画面では直せない欄） */
    recordedAncestors(pedigree) {
        const byId = this._byId(this.load()?.birds || []);
        return Object.fromEntries(Object.keys(this.createEmptyPedigree()).map(k => [k, this._recordedAt(pedigree, k.split('_'), byId)]));
    },

    /** 入力した血統（entered）を、登録済みの親の記録と合わせた全部 */
    mergePedigree(entered) { return this._pedigreeOf(entered, this._byId(this.load()?.birds || [])); },

    /**
     * 保存する形にそろえる: 個体の記録が持つのは、自分の父母の番号と、手で書いた祖先だけ。登録済みの親の記録から分かる祖先と、
     * 登録済みの（または消したときの控えのある）親の名前・コードと、羽色から作れる名前は持たない。前の版が書いた写しは、親の記録と同じ値のものだけを外す（違う値は消さない）
     */
    _ownOnly(data) {
        const byId = this._byId(data.birds);
        data.birds.forEach(b => {
            this._ownName(b);
            const p = b.pedigree = { ...this.createEmptyPedigree(), ...(b.pedigree || {}) };
            ['sire', 'dam'].forEach(side => {
                p[side] = p[side] || b[side]?.id || null;
                if (p[side] && (byId.has(p[side]) || this._gone(data, p[side]))) b[side] = null;
            });
        });
        // 奥の欄から外す。先に手で書いた祖先がある欄は、それが誰の親かの目印なので残す
        const fields = Object.keys(this.createEmptyPedigree()).filter(k => k.includes('_')).sort((a, b) => b.split('_').length - a.split('_').length);
        data.birds.forEach(b => fields.forEach(k => {
            const p = b.pedigree;
            if (p[k] && !p[k + '_sire'] && !p[k + '_dam'] && this._recordedAt(p, k.split('_'), byId) === p[k]) p[k] = null;
        }));
        return data;
    },

    /** 画面と計算が読む形: 保存した記録に、いまの登録から求めた血統欄と、父・母の名前とコードを付ける */
    _resolved(bird, byId, data) {
        const pedigree = this._pedigreeOf(bird.pedigree, byId), named = side => {
            const ref = pedigree[side] && (byId.get(pedigree[side]) || this._gone(data, pedigree[side]));
            return ref ? { id: pedigree[side], name: ref.name || '', code: ref.code || '' } : bird[side] || null;
        };
        return { ...bird, sire: named('sire'), dam: named('dam'), pedigree };
    },

    /** 父（母）が別の個体に替わったら、前の父（母）につながる祖先を外す。不明だった父（母）が分かっただけなら、手で入力した祖先は残す */
    dropReplacedParent(pedigree, previous) {
        const out = { ...pedigree };
        ['sire', 'dam'].filter(side => (previous || {})[side] && previous[side] !== (out[side] || null)).forEach(side => {
            Object.keys(out).filter(k => k.startsWith(side + '_')).forEach(k => { out[k] = null; });
        });
        return out;
    },

    // ========================================
    // 記録の読み（genetics.php の BirdRecord の答え）
    // ========================================

    /** 遺伝によらない欄の形をそろえる。親は ID・名前・コードだけ持つ（手で書いたファイルは親の記録を丸ごと持つことがあり、12世代で保存容量を使い切る） */
    _shape(bird) {
        if (!bird.genotype || typeof bird.genotype !== 'object') bird.genotype = {};
        ['sire', 'dam'].forEach(side => { const p = typeof bird[side] === 'string' && bird[side] ? { id: bird[side] } : bird[side]; if (p && typeof p === 'object') bird[side] = { id: p.id ?? null, name: p.name || '', code: p.code || '' }; });
        if (!bird.pedigree) bird.pedigree = { ...this.createEmptyPedigree(), sire: bird.sire?.id || null, dam: bird.dam?.id || null };
        return bird;
    },

    /** サーバーに送るもの: 性別・遺伝子型・羽色だけ（名前・コード・メモは送らない） */
    _sent({ sex, genotype, observed, phenotype }) { return { sex, genotype, observed, phenotype }; },

    /** 記録をまとめて1回で聞く。つながらない・答えが読めないときは例外 */
    async _askRecords(items) {
        if (!items.length) return [];
        const answer = await askServer(JSON.stringify({ action: 'records', items: items.map(i => ({ do: i.do, bird: this._sent(i.bird) })) }), 60000);
        // 答えの形が崩れていれば、読めなかったものとして扱う（以前は、読みの無い答えを受けて、登録画面が同じ問い合わせを繰り返し続けた）
        const whole = (a, i) => a?.view && typeof a.view === 'object' && (items[i].do === 'view' || a.record?.genotype);
        if (!answer?.success || answer.items?.length !== items.length || !answer.items.every(whole)) throw new Error(answer?.error || 'incomplete answer');
        return answer.items;
    },

    /** サーバーが直した記録を、個体に入れる */
    _take(bird, { record, view }) {
        bird.genotype = record.genotype;
        bird.observed = record.observed;
        if (record.renamed && this._nameOf(record.observed, view.name)) delete bird.phenotype;   // 色が決まらなければ、書いてあった名前を残す
        return this._ownName(bird, view);
    },

    /**
     * 羽色の名前は、羽色の記録（無ければ遺伝子型）から、そのたびに作る（phenotypeLabel）。記録の phenotype が持つのは、
     * 取り込んだファイルなどに書かれていた、作れない名前だけ。作れる名前と同じ文字（日本語か英語）なら外す
     */
    _ownName(bird, view = this.knownView(bird)) {
        const key = bird.observed?.baseColor, def = key ? (typeof COLOR_MASTER !== 'undefined' && COLOR_MASTER[key]) || {} : view?.name || {};
        if (!bird.phenotype || [def.ja, def.en, key && this.getColorLabel(key)].includes(bird.phenotype)) delete bird.phenotype;
        return bird;
    },

    /** 羽色の名前（いまの言語）。定義に無い組み合わせは、サーバーが作った名前 {ja, en} */
    _nameOf(observed, name) {
        return observed?.baseColor ? this.getColorLabel(observed.baseColor) : name ? name[LANG === 'ja' ? 'ja' : 'en'] : '';
    },

    _views: new Map(),
    _asking: new Map(),
    _wanted: new Map(),
    _redraw: new Set(),
    _failed: new Map(),
    _redrawLater: new Set(),
    _later: 0,
    _again: 0,
    _viewKey(bird) { const { baseColor, darkness } = bird.observed || {}; return JSON.stringify([bird.sex, bird.genotype, baseColor, darkness]); },

    /**
     * 個体の記録の読み（BirdRecord::view の答え）。まだ聞いていなければ null を返し、ほかの個体の分とまとめて聞く。
     * redraw を渡すと、答えが届いたあとに呼ぶ
     */
    view(bird, redraw = null) {
        const key = this._viewKey(bird), view = this._views.get(key);
        if (view) return view;
        if (redraw) this._redraw.add(redraw);
        if (!this._wanted.size) setTimeout(() => this._readWanted());
        this._wanted.set(key, bird);
        return null;
    },

    /** もう聞いてある読み（無ければ undefined。聞きには行かない） */
    knownView(bird) { return this._views.get(this._viewKey(bird)); },

    _retry() {
        clearTimeout(this._later);
        if (!this._failed.size) return;
        this._failed.forEach((bird, key) => this._wanted.set(key, bird)); this._redrawLater.forEach(draw => this._redraw.add(draw));
        this._failed.clear(); this._redrawLater.clear();
        this._readWanted(true);
    },

    async _readWanted(again = false) {
        const wanted = [...this._wanted], redraw = [...this._redraw];
        this._wanted.clear(); this._redraw.clear();
        try { await this.views(wanted.map(([, bird]) => bird)); }
        catch (e) {
            if (!again) showToast(askFailure(e), 'error');
            // つながり直したら、自分で読み直して描き直す（以前は「?」や前の言語の名前が、画面を開き直すまで残った）。続けて失敗した分も合わせて残す
            wanted.forEach(([key, bird]) => this._failed.set(key, bird)); redraw.forEach(draw => this._redrawLater.add(draw));
            clearTimeout(this._later);
            this._later = setTimeout(() => this._retry(), 15000);
            return;
        }
        redraw.forEach(draw => draw());
    },

    /** 個体の記録の読みを、聞いていないものだけ聞いてから返す。つながらないときは例外 */
    async views(birds) {
        const keyed = new Map(birds.map(b => [this._viewKey(b), b])), missing = [...keyed].filter(([key]) => !this._views.has(key) && !this._asking.has(key));
        if (missing.length) {
            const asked = this._askRecords(missing.map(([, { sex, genotype, observed }]) => ({ do: 'view', bird: { sex, genotype, observed: { baseColor: observed?.baseColor, darkness: observed?.darkness } } })))
                .then(answers => missing.forEach(([key], i) => this._views.set(key, answers[i].view))).finally(() => missing.forEach(([key]) => this._asking.delete(key)));
            missing.forEach(([key]) => this._asking.set(key, asked));
        }
        await Promise.all([...keyed.keys()].map(key => this._asking.get(key)));   // 聞いている途中の個体は、同じ答えを待つ
        return birds.map(b => this._views.get(this._viewKey(b)));
    },

    /** 遺伝子型の短い表示（健康チェックの親の一覧など）。まだ聞いていなければ '?' */
    shortGenotype(bird) {
        return this.view(bird, refreshHealthSelectors)?.short || '?';
    },

    /**
     * 登録の入力（[{sex, known, unknown, colour, …}]）から、保存する記録を作る。羽色との照合・相は genetics.php の BirdForm（infer.php の form）が決める。
     * つながらない・答えが読めないときは例外
     * @return {Promise<Array<{genotype, observed, phases}|{error, phases}>>}
     */
    async recordsFromForm(items) {
        const answer = items.length ? await askServer(JSON.stringify({ action: 'form', items }), 60000) : { success: true, items: [] };
        if (!answer.success || answer.items.length !== items.length) throw new Error(answer.error || 'incomplete answer');
        return answer.items;
    },

    /**
     * まとめて読むあいだ、保存データの読み直し（JSON の解析）を1回にする。fn の中は読むだけにする（同じ記録を使い回すため）。
     * 繁殖計画は個体を何千回も引くので、毎回読み直すと画面が8秒固まっていた
     */
    withSnapshot(fn) {
        if (this._snapshot) return fn();
        this._snapshot = this.load();
        try { return fn(); } finally { this._snapshot = null; this._resolvedFor = null; }
    },

    load() {
        if (this._snapshot) return this._snapshot;
        const raw = this._read(this.STORAGE_KEY);
        try {
            const data = raw ? JSON.parse(raw) : null;
            if (data && !Array.isArray(data.birds)) throw new Error('no birds list');
            if (data) data.birds = data.birds.filter(b => b && typeof b === 'object');   // 壊れた1件で、画面全体を止めない
            return data && this._ownOnly(data);
        } catch (e) {
            console.error('BirdDB load error:', e);
            if (raw) this.keepBroken(this.STORAGE_KEY, raw);
            return null;
        }
    },

    /** この保存データを最後に開いた、アプリの部品の印。別の窓が新しい部品で開いたあと、古い窓が書くと、古い部品の知らない欄が欠ける */
    BUILD_KEY: 'genoforge_build',
    _claim() {
        try { if (typeof APP_BUILD !== 'undefined') localStorage.setItem(this.BUILD_KEY, APP_BUILD); } catch (e) { /* 空きが無い: いま入っている印を見張る */ }
        try { this._claimed = localStorage.getItem(this.BUILD_KEY); } catch (e) { /* 読めないことは _read が扱う */ }
    },
    _outdated() { try { const now = localStorage.getItem(this.BUILD_KEY); return !!now && this._claimed !== undefined && now !== this._claimed; } catch (e) { return false; } },

    _blind: new Set(),   // 読むこと自体が失敗したもの。「何も無い」とは違うので、読めるようになるまで上書きしない（以前は、1回の失敗で空の登録に替わった）
    _read(key) {
        try { const raw = localStorage.getItem(key); this._blind.delete(key); return raw; }
        catch (e) { console.error('BirdDB: could not read', key, e); this._blind.add(key); return null; }
    },
    /** 上書きを止めている理由（画面の文の名前）。止めていなければ ''。key を省くと、どれか1つでも */
    lockReason(key) {
        if (this._outdated()) return 'page_outdated';
        const has = set => (key ? set.has(key) : set.size > 0);
        return has(this._unkept) ? 'storage_locked' : has(this._blind) ? 'storage_unread' : '';
    },

    /** 読めない保存データは、空で上書きする前に、元の文字列を別の名前で残す。知らせは画面の用意ができてから app.js が出す */
    brokenKeys: [],
    _unkept: new Set(),   // 別の名前で残せなかったもの（保存の空きが無い）。元の文字列を消さないように、上書きもしない
    /** 残せたら、残した名前。残せなければ null */
    keepBroken(key, raw) {
        const kept = key + '_broken';
        try {
            const same = Object.keys(localStorage).find(k => k.startsWith(kept) && localStorage.getItem(k) === raw);   // もう残してある（読むたびに写しを増やさない）
            const name = same || (localStorage.getItem(kept) ? `${kept}_${Date.now()}` : kept);
            if (!same) localStorage.setItem(name, raw);
            if (!this.brokenKeys.includes(name)) this.brokenKeys.push(name);
            this._unkept.delete(key);
            return name;
        } catch (e) { console.error('BirdDB: could not keep the unreadable data:', e); this._unkept.add(key); return null; }
    },

    // ── 登録が変わったことの知らせ ── 登録を変える側は画面を描き直さない。保存すると、ここから画面（onChange で受ける側）へ届く
    _listeners: [],
    onChange(redraw) { this._listeners.push(redraw); },

    /** 登録の中身が変わった。このタブの保存は _store が呼ぶ。別のタブの変更と、ページの復元は app.js が呼ぶ */
    changed() {
        this._revision = (this._revision || 0) + 1;   // 計画・健康評価の結果が、いまの登録と合っているかの目印
        this._announce();
    },

    /** 画面へ知らせる。続けて何度変わっても、いまの処理が終わったあとに1回にまとめる */
    _announce() {
        if (this._announcing) return;
        this._announcing = true;
        Promise.resolve().then(() => { this._announcing = false; this._listeners.forEach(redraw => redraw()); });
    },

    save(data, full) { return this._store(this.STORAGE_KEY, data, full); },

    /**
     * 更新日時は「中身が変わった」印（家系図・計算の結果・登録画面が、記録が変わったかをこれで見る）。どの道から保存しても、
     * 中身が変わったのに日時が同じ個体には、ここで付け直す（以前は、控えの取り込みが付けず、家系図が古い遺伝子型のまま残った）
     */
    _stamp(key, data) {
        let old;
        try { old = this._ownOnly(JSON.parse(localStorage.getItem(key))); } catch (e) { return; }   // まだ何も無いか、読めない
        const body = ({ updatedAt, createdAt, ...rest }) => JSON.stringify(Object.entries(rest).sort()), before = new Map(old.birds.map(b => [b.id, b]));
        data.birds.forEach(b => { const was = before.get(b.id); if (was && was.updatedAt === b.updatedAt && body(was) !== body(b)) b.updatedAt = new Date().toISOString(); });
    },

    _store(key, data, full = 'storage_full') {
        const locked = this.lockReason(key);
        if (locked) { if (typeof showToast === 'function') showToast(uiText(locked), 'error'); return false; }
        try {
            this._stamp(key, this._ownOnly(data));
            localStorage.setItem(key, JSON.stringify(data));
            this.changed();
            return true;
        } catch (e) {
            console.error('BirdDB save error:', e);
            if (typeof showToast === 'function') showToast(uiText(full), 'error');
            return false;
        }
    },

    generateId() {
        const prefix = this._currentMode === 'demo' ? 'demo_' : 'bird_';
        return prefix + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    },

    _codePrefix(data) { return this._currentMode === 'demo' ? 'DEMO' : (data?.settings?.codePrefix || 'GF'); },
    _sexCode(sex) { return { male: 'M', female: 'F' }[sex] || 'U'; },

    generateCode(sex) {
        const data = this.load();
        const prefix = this._codePrefix(data);
        const year = new Date().getFullYear().toString().slice(-2);
        const sexCode = this._sexCode(sex);
        // その年の番号の最大の次。消した個体の番号（_keepNumber の控え）も使わない: 紙の血統書や足環に残っている番号が、別の鳥を指す（以前は羽数 + 1 で、1羽消したあとの登録が、残っている個体と同じコードになった）
        const head = prefix + year, used = (data?.birds || []).flatMap(b => [b.code, b.sire?.code, b.dam?.code]).concat(Object.values(data?.gone || {}).map(g => g.code)).filter(c => typeof c === 'string' && c.startsWith(head));   // 消した親のコードは、控えか、子の記録に残っている
        const numbers = [Number(data?.settings?.lastNumber?.[head]) || 0, ...used.map(c => Number((/^[MFU](\d+)$/.exec(c.slice(head.length)) || [])[1]) || 0)];
        return `${head}${sexCode}${String(Math.max(0, ...numbers) + 1).padStart(3, '0')}`;
    },

    /** 自動で付けた番号の個体を消すとき、その番号を控える（同じ年の番号の最大） */
    _keepNumber(data, code) {
        const [, head, , n] = /^(.*\d\d)([MFU])(\d{3,})$/.exec(code || '') || [];
        if (!head || !head.startsWith(this._codePrefix(data))) return;
        const last = data.settings?.lastNumber || {};
        data.settings = { ...(data.settings || {}), lastNumber: { ...last, [head]: Math.max(Number(last[head]) || 0, Number(n)) } };
    },

    /** 登録の全個体（_resolved の形）。withSnapshot の中では、同じ答えを使い回す */
    getAllBirds() {
        const data = this.load();
        if (!data) return [];
        if (this._resolvedFor?.data === data) return this._resolvedFor.birds;
        const byId = this._byId(data.birds), birds = data.birds.map(b => this._resolved(b, byId, data));
        if (this._snapshot) this._resolvedFor = { data, birds, byId: this._byId(birds) };
        return birds;
    },

    getBird(id) {
        if (this._snapshot) { this.getAllBirds(); return this._resolvedFor?.byId.get(id) || null; }
        const data = this.load(), byId = this._byId(data?.birds || []), bird = byId.get(id);
        return bird ? this._resolved(bird, byId, data) : null;
    },

    /** 登録から消した個体の控え。番号が「constructor」などでも、組み込みの名前に当てない */
    _gone(data, id) { return data?.gone && Object.prototype.hasOwnProperty.call(data.gone, id) ? data.gone[id] : null; },

    /** 血縁と、同じ系統の続けがけの世代数を数えるためだけに要る、登録から消した個体（控えに血統が残っているもの） */
    leftBirds() { return Object.values(this.load()?.gone || {}).filter(g => g && g.pedigree && !this.getBird(g.id)).map(g => ({ genotype: {}, observed: {}, inbreedingGen: 0, ...g, away: true })); },

    /**
     * 相（連鎖する座位の並べ方）の推定に使う、近い親子の記録 { id, birds }。親子のつながりで5つ先まで（親・子・兄弟姉妹・相手と、その親子）。登録から消した個体の控えも入れる。
     * bird は、登録画面で直している途中の記録でもよい（番号が無ければ、その場かぎりの番号を付ける）。送るのは、その場かぎりの番号・性別・羽色・遺伝子型・父母だけ
     */
    kinOf(bird) {
        return this.withSnapshot(() => {
            const { of, ancestor } = PairJudge.numbering(), self = { ...bird, id: bird.id || PairJudge.PLACE + 'new' };
            const up = b => ['sire', 'dam'].map(side => ancestor(b.pedigree?.[side] || b[side]?.id, side)), records = new Map(), young = new Map();
            [self, ...[...this.getAllBirds(), ...this.leftBirds()].filter(b => b.id !== self.id)].forEach(b => {
                const n = of(b.id), parents = up(b);
                records.set(n, { id: n, sex: b.sex, observed: { baseColor: b.observed?.baseColor, darkness: b.observed?.darkness }, genotype: b.genotype || {}, pedigree: { sire: parents[0], dam: parents[1] } });
                parents.filter(Boolean).forEach(p => young.set(p, [...(young.get(p) || []), n]));
            });
            const id = of(self.id), near = new Set([id]);
            for (let step = 0, edge = [id]; step < 5 && edge.length; step++) {
                edge = edge.flatMap(n => [...Object.values(records.get(n)?.pedigree || {}), ...(young.get(n) || [])]).filter(n => n && !near.has(n) && near.add(n));
            }
            return { id, birds: [...near].map(n => records.get(n)).filter(Boolean) };
        });
    },

    /** 交配計算に使う遺伝子型。並べ方が決まっていない組は、登録の親子の記録から求めた並べ方（確率）が入る（genetics.php の KinPhases）。つながらないときは例外 */
    async phasedGenotype(bird) {
        const answer = await askServer(JSON.stringify({ action: 'phases', ...this.kinOf(bird) }));
        if (!answer.success) throw new Error(answer.error || 'phases');
        return answer.genotype;
    },

    /** 個体のいまの状態。'' は繁殖に使える。ほかは、繁殖計画の候補から外す（血統・一覧には残る） */
    STATUSES: ['', 'resting', 'moved', 'dead'],
    isAway(bird) { return !!bird?.status && this.STATUSES.includes(bird.status); },

    /** 登録に無い個体の名前とコード（消したときの控えか、子の記録に残っているもの）。無ければ null */
    keptRef(id) {
        const gone = this._gone(this.load(), id);
        if (gone) return gone;
        for (const b of this.getAllBirds()) for (const side of ['sire', 'dam']) if (b[side]?.id === id && (b[side].name || b[side].code)) return b[side];
        return null;
    },

    addBird(bird) {
        const data = this.load();
        if (!data) {
            this.init();
            if (this.load()) return this.addBird(bird);
            this.save({ version: this.VERSION, birds: [] });   // 保存できないブラウザ: 失敗を知らせて終わる（以前はここが終わらずに落ちた）
            return null;
        }

        // 登録から消した個体と同じ鳥だと利用者が答えたとき（relink）は、その番号で登録し、子孫の記録とのつながりを戻す
        const back = bird.relink && !data.birds.some(b => b.id === bird.relink) ? bird.relink : null;   // 別の窓で戻されていたら、同じ番号を2羽に付けない
        const newBird = this._newRecord(bird, back || this.generateId());
        data.birds.push(newBird);
        if (back && data.gone) { this._takeOver(newBird, data.gone[newBird.id]); delete data.gone[newBird.id]; }
        this._applyLinks(data, bird.links, newBird.id);
        return this.save(data) ? this.getBird(newBird.id) : null;
    },

    /** 登録の入力（遺伝子型と羽色は、サーバーの答え）から、保存する記録を作る（保存はしない） */
    _newRecord(bird, id) {
        const now = new Date().toISOString();

        const given = bird.pedigree || {};
        const idOf = p => (typeof p === 'string' ? p : p?.id) || null;   // 名前だけの親（id 無し）は、番号の欄に入れない
        const pedigree = this.mergePedigree({ ...given, sire: given.sire || idOf(bird.sire), dam: given.dam || idOf(bird.dam) });

        return {
            id,
            name: bird.name || '',
            code: bird.code || this.generateCode(bird.sex),
            sex: bird.sex || 'unknown',
            birthDate: bird.birthDate || '',
            sire: bird.sire || null,
            dam: bird.dam || null,
            lineage: bird.lineage || '',
            observed: bird.observed || {},
            genotype: bird.genotype || {},
            pedigree: pedigree,
            phenotype: bird.phenotype || '',
            inbreedingGen: bird.inbreedingGen || 0,
            ...(this.isAway(bird) ? { status: bird.status } : {}),
            ...(bird.fromParents?.length ? { fromParents: bird.fromParents } : {}),   // 親の記録から導いた座位（交配結果からの登録）。親を直したときに、見直す個体を言うため
            notes: bird.notes || '',
            createdAt: now,
            updatedAt: now
        };
    },

    /** 血統欄（親から曾祖父母まで）にこの個体が書かれている個体 */
    descendantsOnRecord(id) {
        return this.getAllBirds().filter(b => b.id !== id && (b.sire?.id === id || b.dam?.id === id || Object.values(b.pedigree || {}).includes(id)));
    },

    /** この個体を祖先に書いている個体（登録済みと、消した個体の控え）。控えだけが残って誰にも書かれていない個体は、血縁にも、同じ名前の候補にも数えない */
    writersOf(id) { return [...this.descendantsOnRecord(id), ...this.leftBirds().filter(b => b.id !== id && Object.values(b.pedigree).includes(id))]; },

    // ── 「同じ鳥か」の規則 ── 名前・コード・手で書いた祖先の文字を比べるのは、どこでもこの3つを使う（送る番号は guardian.js の PairJudge.numbering）

    /** 比べるための形: 全角半角・大小文字・空白の数・濁点の分け方・見えない文字の違いを無くす。保存してある文字は書き換えない */
    nameKey(value) {
        return String(value ?? '').normalize('NFKC').replace(/[\u00ad\u200b-\u200f\u2060\ufe00-\ufe0f\ufeff]/g, '').replace(/\s+/g, ' ').trim().toLowerCase();
    },

    /** 「分からない」と書いた文字か（どの言語の画面でも）。同じ文字が2か所にあっても、同じ1羽ではない */
    _unknownWords: new Set(['不明', '不詳', '未詳', '未確認', 'わからない', '分からない', '無し', 'なし', 'unknown', 'not known', 'n/a', 'na', 'none', 'unbekannt', 'inconnu', 'inconnue', 'sconosciuto', 'sconosciuta', 'desconocido', 'desconocida',
        'tidak diketahui', 'ไม่ทราบ', 'ไม่รู้', 'desconhecido', 'desconhecida', 'onbekend', 'hindi alam', 'di alam', '不明♂', '不明♀']),
    isUnknownName(value) {
        const key = this.nameKey(value).replace(/^[(\[（]+|[)\]）]+$/g, '');
        return /^[\s?？\-‐-―−ー_.…・*/~〜xX×]*$/.test(key) || this._unknownWords.has(key);
    },

    /** 番号の分かる個体（登録・消した個体の控え・子の記録に残る親）の番号。ここに無い血統欄の値は、手で書いた文字 */
    knownIds() {
        return new Set([...this.getAllBirds().flatMap(b => [b.id, b.sire?.id, b.dam?.id]), ...Object.keys(this.load()?.gone || {})].filter(Boolean).map(String));
    },

    /**
     * 登録から消した親や祖先のうち、名前か識別コードが同じもの。無ければ null。返す: {id, name, birds: その個体を記録に持つ個体}。
     * 性別は、どちらかが分からなければ問わない。登録済みの個体（id）では、つなぐと自分の祖先が自分になるものを入れない
     */
    goneBird({ id = null, name, code, sex, pedigree }) {
        const data = this.load(), known = new Set((data?.birds || []).map(b => b.id)), found = new Map(), open = s => !['male', 'female'].includes(s), same = (a, b) => !!this.nameKey(a) && this.nameKey(a) === this.nameKey(b);
        const add = (ref, side) => { const theirs = open(ref?.sex) ? side : ref.sex; if (ref?.id && !known.has(ref.id) && (open(theirs) || open(sex) || theirs === sex) && (same(ref.name, name) || same(ref.code, code))) found.set(ref.id, ref); };
        Object.values(data?.gone || {}).forEach(ref => add(ref));
        (data?.birds || []).forEach(b => { add(b.sire, 'male'); add(b.dam, 'female'); });
        const above = new Set();
        if (id) this.withSnapshot(() => Object.values(pedigree || {}).forEach(up => this.getAllAncestorIds(up, above)));
        for (const ref of found.values()) {
            const birds = this.writersOf(ref.id);
            if (birds.length && !(id && (above.has(ref.id) || birds.some(b => b.id === id || above.has(b.id))))) return { id: ref.id, name: birdTag(ref), birds };
        }
        return null;
    },

    /**
     * 手で書いた祖先（登録にも控えにも無い文字）のうち、この個体の名前・コードと同じ文字のもの。登録から消した個体の控えに書いてあるものも見る
     * （以前は登録済みの個体の記録だけを見ていて、控えにだけ名前がある祖先を登録すると、聞かれないまま血縁が切れた）。
     * つなぐと、ありえない親子になる個体（自分の祖先・先に生まれた子）は入れない。返す: { text, birds }。無ければ null
     */
    handwrittenAncestor({ id, name, code, sex, birthDate, pedigree }) {
        const mine = new Set([name, code, name && code ? birdTag({ name, code }) : ''].filter(v => !this.isUnknownName(v)).map(v => this.nameKey(v)));
        return this.withSnapshot(() => {
            const live = this.getAllBirds(), all = [...live, ...this.leftBirds()], known = new Set(live.map(b => b.id)), above = new Set(), data = this.load(), texts = new Set();
            Object.values(pedigree || {}).forEach(up => this.getAllAncestorIds(up, above));
            const birds = all.filter(b => b.id !== id && !above.has(b.id) && !(birthDate && b.birthDate && b.birthDate <= birthDate)
                && Object.entries((data.birds.find(x => x.id === b.id) || b).pedigree || {}).filter(([k, v]) => v && !known.has(v) && !this._gone(data, v) && mine.has(this.nameKey(v)) && (sex === 'male' ? /sire$/ : /dam$/).test(k)).map(([, v]) => texts.add(v)).length);
            return birds.length && ['male', 'female'].includes(sex) ? { text: [...texts][0], texts: [...texts], birds, sex } : null;
        });
    },

    /**
     * 「同じ鳥」と答えた祖先を、登録した個体の番号に替える（保存はしない。登録と同じ1回の保存に入れる: 別々に保存すると、空きが足りないときに、登録だけ済んで血縁が切れる）。
     * links: handwrittenAncestor の答え（書いた文字。性別の合う欄だけ）と、goneBird の答え { id }（消した個体の番号。控えも片づける）
     */
    _applyLinks(data, links, id) {
        const now = new Date().toISOString();
        (links || []).forEach(({ texts, birds, sex, id: gone }) => {
            const from = texts || [gone], wanted = texts && new Set(birds.map(b => b.id)), fits = k => !texts || (sex === 'male' ? /sire$/ : /dam$/).test(k);
            const turn = p => Object.keys(p || {}).filter(k => from.includes(p[k]) && fits(k)).map(k => { p[k] = id; }).length;
            data.birds.filter(b => b.id !== id && (!wanted || wanted.has(b.id))).forEach(b => {
                const turned = turn(b.pedigree);
                ['sire', 'dam'].forEach(side => { if (from.includes(b[side]?.id)) b[side] = null; });
                if (turned) b.updatedAt = now;
            });
            Object.values(data.gone || {}).filter(g => g && (!wanted || wanted.has(g.id))).forEach(g => turn(g.pedigree));
            if (!texts && data.gone) { this._takeOver(data.birds.find(b => b.id === id), data.gone[gone]); delete data.gone[gone]; }
        });
    },

    /**
     * 登録から消した個体と「同じ鳥」だと答えた: 新しい記録で空いている祖先の欄と近親の世代数を、控えから引き継ぐ。書いてある欄は、いま書いたほうが正しい
     * （以前は控えを捨てていて、親の欄を空けたまま登録し直すと、全兄弟の組が「血縁なし・安全」になった）
     */
    _takeOver(bird, gone) {
        if (!bird || !gone) return;
        const kept = [], from = gone.pedigree || {}, now = bird.pedigree = { ...this.createEmptyPedigree(), ...(bird.pedigree || {}) };
        Object.keys(now).sort((a, b) => a.split('_').length - b.split('_').length).forEach(k => {
            const child = k.replace(/(^|_)(sire|dam)$/, '');   // この祖先の子の位置。別の個体に替わっていれば、その先は別の血統
            if (now[k] || !from[k] || from[k] === bird.id || (child && now[child] !== from[child])) return;
            now[k] = from[k];
            const known = this.getBird(from[k]) || this.keptRef(from[k]);
            if (k === 'sire' || k === 'dam') bird[k] = { id: from[k], name: known?.name || '', code: known?.code || '' };
            kept.push(`${this.positionName(k)}: ${known ? birdTag(known) : from[k]}`);
        });
        if (!bird.inbreedingGen && gone.inbreedingGen) { bird.inbreedingGen = gone.inbreedingGen; kept.push(`${uiText('inbreeding_gen')}: ${gone.inbreedingGen}`); }
        if (kept.length && typeof showToast === 'function') showToast(uiText('relink_kept').replace('{items}', () => kept.join(' / ')), 'info');
    },

    /** 登録済みの（か、消して控えのある）個体に、「同じ鳥」と答えた祖先をまとめてつなぐ（読み込みのあと）。pairs は [個体の番号, links の1つ] */
    linkAncestors(pairs) {
        const data = this.load();
        // どこにも無くなった個体には、つながない（書いてある名前が、どこにも無い番号に替わる）
        pairs.filter(([id]) => data.birds.some(b => b.id === id) || this._gone(data, id)).forEach(([id, link]) => this._applyLinks(data, [link], id));
        return this.save(data);
    },

    /**
     * 登録から消した親（控えに血統がある）の父母を、子孫の画面で直した: 控えと、同じ親を書いてあるほかの記録の写しも直す。
     * 以前は、画面では直っているのに、血縁の計算は控えの古い血統を使った。was・now は、直す前と後の、すべての位置の血統欄。
     * 読み込んだファイルの空欄は「書いていない」だけかもしれないので、消したことにはしない（blanks = false）
     */
    _correctGone(data, was, now, blanks = true) {
        const keys = Object.keys(this.createEmptyPedigree()), under = keys.filter(k => k.includes('_')).sort((a, b) => a.split('_').length - b.split('_').length);
        under.forEach(k => {
            const cut = k.lastIndexOf('_'), at = k.slice(0, cut), side = k.slice(cut + 1), parent = now[at], gone = parent && was?.[at] === parent ? this._gone(data, parent) : null;
            if (!gone?.pedigree || (was[k] || null) === (now[k] || null)) return;
            const value = now[k] || null;
            // 間の祖先が別の個体に替わって空いた欄は、「親を消した」ではない（以前は、母を替えただけで、消した祖母の父が控えから消えた）
            const sameWay = at.split('_').every((_, i, a) => { const up = a.slice(0, i + 1).join('_'); return (was[up] || null) === (now[up] || null); });
            if (!value && !(blanks && sameWay)) return;
            // 位置 at の親の、side の側を value に替える。人が替わったら、その先の祖先は別の個体のものなので外す
            const put = (p, from) => { const f = from ? `${from}_${side}` : side; if (!keys.includes(f) || (p[f] || null) === value) return false; keys.filter(x => x.startsWith(f + '_')).forEach(x => { p[x] = null; }); p[f] = value; return true; };
            put(gone.pedigree, '');
            const at2 = p => keys.filter(x => p[x] === parent).map(x => put(p, x)).some(Boolean);
            data.birds.forEach(b => { if (b.pedigree && at2(b.pedigree)) b.updatedAt = new Date().toISOString(); });
            Object.values(data.gone).forEach(g => { if (g?.pedigree) at2(g.pedigree); });
        });
    },

    /** 親の性別が変わった: 子の記録の父と母を入れ替える。もう一方の欄に、性別の合う個体が居る子は、入れ替えられないのでそのまま残す（一覧に ⚠️ が出る） */
    _swapMovedParents(birds, parentId) {
        const sexOf = id => birds.find(b => b.id === id)?.sex, moved = sexOf(parentId), keys = Object.keys(this.createEmptyPedigree());
        birds.filter(b => b.pedigree && (b.pedigree.sire === parentId || b.pedigree.dam === parentId)).forEach(child => {
            if (!['male', 'female'].includes(moved)) return;   // 性別が分からなくなっただけなら、親の欄は動かさない
            const p = child.pedigree, now = p.sire === parentId ? 'sire' : 'dam', fits = moved === 'male' ? 'sire' : 'dam';
            if (now === fits) return;
            const other = p[fits];
            if (other && (!sexOf(other) || sexOf(other) === moved)) return;
            const turned = k => k.replace(/^(sire|dam)/, side => (side === 'sire' ? 'dam' : 'sire'));
            child.pedigree = Object.fromEntries(keys.map(k => [k, p[turned(k)] || null]));
            [child.sire, child.dam] = [child.dam || null, child.sire || null];
            child.updatedAt = new Date().toISOString();
        });
    },

    updateBird(id, updates) {
        const data = this.load();
        const index = data.birds.findIndex(b => b.id === id);
        if (index === -1) return null;

        const { links, ...given } = updates; updates = given;
        const shown = this._pedigreeOf(data.birds[index].pedigree, this._byId(data.birds));
        const oldPedigree = data.birds[index].pedigree, oldSex = data.birds[index].sex;
        if (updates.sire !== undefined || updates.dam !== undefined || updates.pedigree) {
            const old = oldPedigree || {}, given = updates.pedigree || old;
            const idOf = side => (updates[side] === undefined ? given[side] || null : typeof updates[side] === 'string' ? updates[side] || null : updates[side]?.id || null);   // 名前だけの親（id 無し）は、番号の欄に入れない
            const next = { ...given, sire: idOf('sire'), dam: idOf('dam') };
            // 血統欄を渡されなければ、替わった親につながる祖先を外す。渡されたら（登録画面）、その値が利用者の入力
            updates = { ...updates, pedigree: this.mergePedigree(updates.pedigree ? next : this.dropReplacedParent(next, old)) };
        }

        // コードを空にして保存したら、登録のときと同じく付け直す。自動で付けたコードの性別の文字（M・F・U）は、性別を直したら合わせる
        const before = data.birds[index], coded = /^(.*\d\d)([MFU])(\d{3,})$/.exec(before.code || ''), sexNow = updates.sex ?? before.sex;
        if (updates.code === '') updates = { ...updates, code: this.generateCode(sexNow) };
        else if (coded && sexNow !== before.sex && (updates.code ?? before.code) === before.code && coded[1].startsWith(this._codePrefix(data)) && coded[2] === this._sexCode(before.sex)) {
            const next = coded[1] + this._sexCode(sexNow) + coded[3];
            updates = { ...updates, code: data.birds.some(b => b.code === next) ? this.generateCode(sexNow) : next };
        }

        const was = data.birds[index], now = data.birds[index] = { ...was, ...updates, updatedAt: new Date().toISOString() };
        if (!this.isAway(now)) delete now.status;
        if (!now.fromParents?.length) delete now.fromParents;
        // 羽色か遺伝子型が変わったら、前の羽色に付いていた独自の名前は残さない
        if (updates.phenotype === undefined && this._viewKey(was) !== this._viewKey(now)) delete now.phenotype;

        if (updates.pedigree) this._correctGone(data, shown, updates.pedigree);
        if (data.birds[index].sex !== oldSex) this._swapMovedParents(data.birds, id);
        this._applyLinks(data, links, id);

        return this.save(data) ? this.getBird(id) : null;
    },

    deleteBird(id) {
        const data = this.load();
        const index = data.birds.findIndex(b => b.id === id);
        if (index === -1) return false;
        // 記録が無くなるので、名前とコードを控え（gone）に移す。一覧・血統書・子孫の欄は、そこから名前を出す
        // 遺伝子型・羽色・血統も残す: 名前だけにすると、子どうしの血縁（曾祖父母より上）と、同じ系統の続けがけの世代数が消える
        const { name, code, sex, genotype, observed, inbreedingGen } = data.birds[index], byId = this._byId(data.birds);
        const inGone = Object.values(data.gone || {}).some(g => Object.values(g?.pedigree || {}).includes(id));
        if (inGone || this.descendantsOnRecord(id).length) data.gone = { ...(data.gone || {}), [id]: { id, name, code, sex, genotype, observed, inbreedingGen, pedigree: this._pedigreeOf(data.birds[index].pedigree, byId) } };
        // この個体の記録からたどっていた祖先も、たどれなくなる: 分かっていた分を子孫の記録へ移す（手で書いた祖先と同じ扱いで、登録画面で直せる）
        data.birds.map(b => [b, this._pedigreeOf(b.pedigree, byId)]).filter(([, all]) => Object.values(all).includes(id)).forEach(([b, all]) => { b.pedigree = all; });
        data.birds.splice(index, 1);
        this._keepNumber(data, code);
        return this.save(data, inGone || data.gone?.[id] ? 'delete_full' : 'storage_full');
    },

    searchBirds(criteria) {
        let birds = this.getAllBirds();
        if (criteria.sex) birds = birds.filter(b => b.sex === criteria.sex);
        if (criteria.lineage) birds = birds.filter(b => b.lineage === criteria.lineage);
        if (criteria.query) {
            const q = this.nameKey(criteria.query), hit = v => this.nameKey(v).includes(q);
            birds = birds.filter(b => hit(b.name) || hit(b.code) || this._colourWords(b).some(hit) || (typeof getPhenotypeDisplay === 'function' && hit(getPhenotypeDisplay(b))));
        }
        return birds;
    },

    /** 検索で当てる羽色の名前: 独自の名前と、羽色の日本語・英語の名前（どの言語の画面でも、どちらでも探せる） */
    _colourWords(bird) {
        const def = COLOR_MASTER[bird.observed?.baseColor] || this.knownView(bird)?.name || {};
        return [bird.phenotype, def.ja, def.en].filter(Boolean);
    },

    /**
     * 個体の羽色の名前（いまの言語）。色のキーがあればその名前。定義に無い組み合わせは、
     * 記録に独自の名前（取り込んだファイルに書かれていたもの）があればそれ、無ければ遺伝子型から作った名前（前の版が保存した、作った名前も、いまの言語に替える）
     */
    phenotypeLabel(bird) {
        const stored = bird.phenotype || '';
        if (bird.observed?.baseColor || !bird.genotype) return this._nameOf(bird.observed) || stored;
        const view = this.view(bird, recordsRead);
        return view?.name && (!stored || [view.name.ja, view.name.en].includes(stored)) ? this._nameOf({ baseColor: view.colour }, view.name) : stored;
    },

    getColorLabel(colorKey, lang = 'ja') {
        // v7.3: keyToLabel関数でローカライズ（動的変換対応）
        if (typeof keyToLabel === 'function') {
            return keyToLabel(colorKey);
        }
        // フォールバック
        return colorKey || '?';
    },

    /**
     * 祖先の木（generations は本鳥を含む世代の数）。登録済みの個体は自分の記録からたどり、記録に無い祖先は、子孫の血統欄に書かれた ID を使う。
     * 名前の分からない個体の先に祖先が書かれていれば、間は {blank: true} にして先へ進む
     * （以前は、登録されていない父や空欄の父の先で打ち切り、手で入力した祖父母が血統書に出なかった）
     */
    getAncestors(id, generations = 3) {
        const bird = this.getBird(id);
        if (!bird) return null;
        const under = (p, side) => Object.fromEntries(Object.entries(p).filter(([k, v]) => v && k.startsWith(side + '_')).map(([k, v]) => [k.slice(side.length + 1), v]));
        // hints: 子孫の血統欄のうち、この個体の祖先にあたる部分
        const build = (id, sex, hints, gen, ref) => {
            if (gen <= 0 || (!id && !Object.keys(hints).length)) return null;
            const b = id ? this.getBird(id) : null, own = (b && b.pedigree) || {};
            const next = side => {
                const parent = own[side] || hints[side] || null;
                const inherited = !own[side] || !hints[side] || own[side] === hints[side] ? under(hints, side) : {};
                const mine = Object.fromEntries(Object.entries(under(own, side)));
                if (!parent && !Object.keys({ ...inherited, ...mine }).length && b?.[side]?.name && gen > 1) return { unregistered: true, name: b[side].name, code: b[side].code || '', sex: side === 'sire' ? 'male' : 'female' };   // 名前だけ書いた親
                return build(parent, side === 'sire' ? 'male' : 'female', { ...inherited, ...mine }, gen - 1, b && b[side]?.id === parent ? b[side] : null);
            };
            const parents = { sire: next('sire'), dam: next('dam') };
            if (b) return { bird: { id: b.id, name: b.name, code: b.code, sex: b.sex, phenotype: b.phenotype, observed: b.observed, genotype: b.genotype }, ...parents };
            // 登録に無い祖先: 消した個体は控えの名前とコード、手で書いた祖先は書いた文字を名前として出す（内部の番号は出さない）
            const known = ref?.name || ref?.code ? ref : this.keptRef(id);
            return id ? { id, sex, unregistered: true, ...(known ? { name: known.name, code: known.code } : /^(bird|demo)_/.test(id) ? {} : { name: id }), ...parents } : { blank: true, sex, ...parents };
        };
        return build(bird.id, bird.sex, {}, generations);
    },

    getOffspring(id) {
        const birds = this.getAllBirds();
        return birds.filter(b => b.pedigree?.sire === id || b.pedigree?.dam === id);
    },

    // ========================================
    // 循環参照検出（v7.0追加）
    // ========================================

    /**
     * 指定した鳥のすべての祖先IDを取得
     * @param {string} birdId - 対象の鳥ID
     * @param {Set} visited - 訪問済みID（無限ループ防止）
     * @returns {Set} 祖先IDのセット
     */
    getAllAncestorIds(birdId, visited = new Set()) {
        if (!birdId || visited.has(birdId)) return visited;
        visited.add(birdId);

        // 血統欄のどの祖先からも、その個体自身の記録へ進む（父母が登録に無くても、祖父母の記録の先まで見る）
        const pedigree = this.getBird(birdId)?.pedigree || {};
        GenoData.ancestors().forEach(field => this.getAllAncestorIds(pedigree[field], visited));

        return visited;
    },

    /**
     * 指定した鳥のすべての子孫IDを取得（血統欄のどこかにこの鳥が書かれている個体と、その子孫）
     * @param {string} birdId - 対象の鳥ID
     * @param {Set} visited - 訪問済みID（無限ループ防止）
     * @returns {Set} 子孫IDのセット
     */
    getAllDescendantIds(birdId, visited = new Set()) {
        const birds = this.getAllBirds(), queue = [birdId];
        while (queue.length) {
            const id = queue.pop();
            if (!id || visited.has(id)) continue;
            visited.add(id);
            birds.forEach(b => { if (Object.values(b.pedigree || {}).includes(id)) queue.push(b.id); });
        }

        return visited;
    },

    /** 親子の輪になる指定の知らせ（11言語） */
    _loopMessages: {
        self: {
            ja: '自分自身を親や祖先にすることはできません', en: 'A bird cannot be its own parent or ancestor', de: 'Ein Vogel kann nicht sein eigener Vorfahre sein',
            fr: 'Un oiseau ne peut pas être son propre ancêtre', it: 'Un uccello non può essere antenato di sé stesso', es: 'Un ave no puede ser su propio ancestro',
            pt: 'Uma ave não pode ser o seu próprio ancestral', nl: 'Een vogel kan niet zijn eigen voorouder zijn', id: 'Burung tidak bisa menjadi leluhurnya sendiri',
            th: 'นกไม่สามารถเป็นบรรพบุรุษของตัวเองได้', tl: 'Hindi maaaring maging ninuno ng sarili ang ibon'
        },
        descendant: {
            ja: '「{name}」はこの個体の子孫なので、親や祖先にはできません', en: '“{name}” is a descendant of this bird, so it cannot be its parent or ancestor', de: '„{name}“ ist ein Nachkomme dieses Vogels und kann daher nicht sein Vorfahre sein',
            fr: '« {name} » est un descendant de cet oiseau et ne peut donc pas être son ancêtre', it: '“{name}” è un discendente di questo uccello, quindi non può esserne un antenato', es: '“{name}” es descendiente de esta ave, así que no puede ser su ancestro',
            pt: '“{name}” é descendente desta ave, por isso não pode ser o seu ancestral', nl: '“{name}” is een nakomeling van deze vogel en kan dus geen voorouder zijn', id: '“{name}” adalah keturunan burung ini, jadi tidak bisa menjadi leluhurnya',
            th: '“{name}” เป็นลูกหลานของนกตัวนี้ จึงเป็นบรรพบุรุษไม่ได้', tl: 'Inapo ng ibong ito si “{name}”, kaya hindi ito maaaring maging ninuno'
        }
    },

    /**
     * 親設定時の循環参照をチェック
     * @param {string|null} currentBirdId - 編集中の鳥ID（新規の場合はnull）
     * @param {string} parentId - 設定しようとしている親のID
     * @returns {object|null} エラーがあれば {error: string}、なければnull
     */
    checkPedigreeLoop(currentBirdId, parentId) {
        if (!parentId || !currentBirdId) return null;
        const message = key => ({ error: (this._loopMessages[key][LANG] || this._loopMessages[key].en).replace('{name}', () => this.getBird(parentId)?.name || parentId) });
        if (currentBirdId === parentId) return message('self');
        // 子孫の側から数えても、選んだ親の祖先から数えても、同じこと: どちらかの記録にしか無いつながりも見つける
        if (this.getAllDescendantIds(currentBirdId, new Set()).has(parentId) || this.getAllAncestorIds(parentId, new Set()).has(currentBirdId)) return message('descendant');
        return null;
    },

    /** 保存の前に、血統欄（親から曾祖父母まで）に自分自身や自分の子孫が居ないかを見る。居れば {error} */
    validatePedigree(currentBirdId, pedigree) {
        // 祖先と子孫を1羽引くたびに保存データを読み直さない（500羽・12世代で2,195回読み直し、保存が十数秒固まった）
        return this.withSnapshot(() => {
            for (const [field, id] of Object.entries(pedigree || {})) { const loop = this.checkPedigreeLoop(currentBirdId, id); if (loop) return { ...loop, field }; }
            return null;
        });
    },

    /**
     * 血統欄の、ありえない組み合わせ: 性別の合わない欄・自分自身の祖先の位置に居る個体・この個体より後に生まれた祖先・この個体より先に生まれた子。
     * 最初の1つを {error, field, key} で返す（key は、同じ食い違いかを見比べる目印）
     */
    pedigreeProblem(currentBirdId, pedigree, birthDate, known = []) {
        return this.withSnapshot(() => {
            const out = [];
            Object.entries(pedigree || {}).filter(([, id]) => id).forEach(([field, id]) => {
                const bird = this.getBird(id), sex = /sire$/.test(field) ? 'male' : 'female', name = birdTag(bird || this.keptRef(id) || { name: id });
                const above = field.split('_').slice(0, -1).map((_, i, a) => a.slice(0, i + 1).join('_'));
                if (above.some(k => pedigree[k] === id) && (bird || !this.isUnknownName(id))) out.push({ key: `repeat|${field}|${id}`, field, error: uiText('ancestor_repeat', { name }) });
                if (!bird) return;
                if (['male', 'female'].includes(bird.sex) && bird.sex !== sex) out.push({ key: `sex|${field}|${id}`, field, error: uiText('ancestor_sex', { name, role: this.positionName(field) }) });
                if (birthDate && bird.birthDate && bird.birthDate >= birthDate) out.push({ key: `date|${field}|${id}|${birthDate}`, field, error: uiText('ancestor_younger', { name, date: bird.birthDate }) });
            });
            if (currentBirdId && birthDate) this.descendantsOnRecord(currentBirdId).filter(c => c.birthDate && c.birthDate <= birthDate).forEach(c =>
                out.push({ key: `child|${c.id}|${birthDate}`, field: '', error: uiText('child_older', { name: birdTag(c), date: c.birthDate }) }));
            return out.find(x => !known.includes(x.key)) || null;
        });
    },

    /** 登録の控え。登録を読めないときは null（空の控えを、書き出せたように見せない） */
    exportJSON() {
        const data = this.load();
        if (!data) return null;
        // 名前を付けて保存した家系図も控えに入れる（別の端末へ移すときに置き去りにしない）
        // デモの書き出しには、自分の家系図を入れない。どちらの登録の控えかも書く
        const maps = this._currentMode === 'demo' ? [] : this.savedFamilyMaps();
        return JSON.stringify({ ...data, mode: this._currentMode, ...(maps.length ? { familyMaps: maps } : {}) }, null, 2);
    },

    /** 名前を付けて保存した家系図（読むのも書くのもここだけ）。読めないときは、上書きする前に元の文字列を残して知らせる */
    savedFamilyMaps() {
        const raw = this._read('familyMaps'), say = (key, values) => { if (typeof showToast === 'function') showToast(uiText(key, values), 'error'); };
        if (this._blind.has('familyMaps')) { say('storage_unread'); return []; }
        try {
            const maps = JSON.parse(raw || '[]');
            if (!Array.isArray(maps)) throw new Error('not a list');
            return maps;
        } catch (e) {
            const kept = this.keepBroken('familyMaps', raw);
            say(kept ? 'storage_broken' : 'storage_locked', { key: kept });
            return [];
        }
    },

    /** 名前を付けて保存した家系図を書く。書けなければ false */
    storeFamilyMaps(maps) { if (this.lockReason('familyMaps')) return false; try { localStorage.setItem('familyMaps', JSON.stringify(maps)); return true; } catch (e) { return false; } },

    /** 控えの家系図を足す。同じ名前で中身も同じものは足さず、中身が違えば「名前 (2)」として足す。足した数を返す。デモでは足さない（自分の家系図に混ざる） */
    _copyMark: / \((?:[2-9]|[1-9]\d)\)$/,   // 自分で付けた連番（2〜99）だけ。「家系 (2024)」の年は、名前の一部
    addFamilyMaps(maps) {
        if (this._currentMode === 'demo') return {};
        const now = this.savedFamilyMaps(), names = new Set(now.map(m => m && m.name)), body = ({ name, savedAt, ...rest }) => JSON.stringify(rest);
        const seen = new Set(now.filter(Boolean).map(m => String(m.name || '').replace(this._copyMark, '') + body(m)));
        let fresh = (Array.isArray(maps) ? maps : []).filter(m => m && typeof m === 'object' && !Array.isArray(m) && typeof m.name === 'string' && FamilyMap.isReadable(m) && !seen.has(m.name.replace(this._copyMark, '') + body(m))).map(m => {
            let name = m.name, n = 2;
            while (names.has(name)) name = `${m.name.replace(this._copyMark, '')} (${n++})`;
            names.add(name);
            return { ...m, name };
        });
        const refused = (Array.isArray(maps) ? maps : []).filter(m => !m || typeof m !== 'object' || typeof m.name !== 'string' || !FamilyMap.isReadable(m)).length;
        // 知らない座位名・羽色のある家系図は、計算が野生型と読んでしまうので足さず、どの個体の何かを言う（ファイルから1枚読むときと同じ）
        const strange = fresh.flatMap(m => FamilyMap.strangeBirds(m)), unread = { ...(refused ? { mapsUnread: refused } : {}), ...(strange.length ? { mapsStrange: strange } : {}) };
        fresh = fresh.filter(m => !FamilyMap.strangeBirds(m).length);
        if (!fresh.length) return unread;
        return this.storeFamilyMaps([...now, ...fresh]) ? { maps: fresh.length, ...unread } : { mapsFailed: fresh.length, ...unread };
    },

    /**
     * 血統が輪になる（自分の先祖が自分になる）親の欄を外す。外すのは mine の個体の欄だけ
     * @returns {string[]} 外した個体の名前とコード
     */
    _breakLoops(birds, mine) {
        const byId = new Map(birds.map(b => [b.id, b])), names = new Set();
        const reaches = (from, goal) => {
            const seen = new Set(), queue = [from];
            while (queue.length) {
                const id = queue.pop();
                if (id === goal) return true;
                if (!id || seen.has(id)) continue;
                seen.add(id);
                const p = byId.get(id)?.pedigree;
                if (p) queue.push(...Object.values(p));
            }
            return false;
        };
        birds.filter(b => mine.has(b.id)).forEach(b => ['sire', 'dam'].forEach(side => {
            const p = b.pedigree || {};
            if (!Object.keys(p).some(k => (k === side || k.startsWith(side + '_')) && p[k] && reaches(p[k], b.id))) return;
            Object.keys(p).forEach(k => { if (k === side || k.startsWith(side + '_')) p[k] = null; });
            b[side] = null;
            names.add(birdTag(b));
        }));
        return [...names];
    },

    /** ファイルの「消した個体の控え」のうち、読めるもの。遺伝子型と血統の両方がそろっているときだけ、血縁の計算にも使う */
    _readGone(gone) {
        const isRecord = v => !!v && typeof v === 'object' && !Array.isArray(v), word = v => (typeof v === 'string' ? v : '');
        return (isRecord(gone) ? Object.values(gone) : []).filter(g => isRecord(g) && typeof g.id === 'string' && g.id).map(g => ({
            id: g.id, name: String(g.name || ''), code: String(g.code || ''), sex: ['male', 'female'].includes(g.sex) ? g.sex : 'unknown',
            ...(isRecord(g.genotype) && isRecord(g.pedigree) ? { genotype: g.genotype, observed: isRecord(g.observed) ? { baseColor: word(g.observed.baseColor), eyeColor: word(g.observed.eyeColor), darkness: word(g.observed.darkness) } : {},
                inbreedingGen: Math.max(0, Math.floor(Number(g.inbreedingGen)) || 0), pedigree: Object.fromEntries(Object.keys(this.createEmptyPedigree()).map(k => [k, word(g.pedigree[k]) || null])) } : {}) }));
    },

    /** 個体の記録にあってよい欄（書き出したファイル・見本・前の版の控えの欄） */
    RECORD_KEYS: ['id', 'name', 'code', 'sex', 'birthDate', 'sire', 'dam', 'pedigree', 'observed', 'phenotype', 'genotype', 'lineage', 'inbreedingGen', 'notes', 'status', 'fromParents', 'createdAt', 'updatedAt', 'relink', 'links'],

    /**
     * 取り込む個体の、読み取れずに使わない欄（欄の名前や値の書き誤り）。黙って捨てると、血縁や「もう居ない」の印が消えたまま計算に使われる。
     * 状態の大文字・小文字と、数字で書いた世代数は、ここでそろえて使う
     */
    _unusedFields(b) {
        const out = [], short = v => String(typeof v === 'object' ? '…' : v).slice(0, 20), filled = v => v !== null && v !== undefined && v !== '';
        const extra = (o, allowed, at) => Object.keys(o || {}).filter(k => !allowed.includes(k) && filled(o[k])).forEach(k => out.push(`${at}${k.slice(0, 20)}`));
        extra(b, this.RECORD_KEYS, '');
        if (filled(b.pedigree)) {
            if (typeof b.pedigree !== 'object' || Array.isArray(b.pedigree)) { out.push('pedigree'); delete b.pedigree; }
            else extra(b.pedigree, Object.keys(this.createEmptyPedigree()), 'pedigree.');
        }
        if (b.observed) {
            const eye = b.observed.eyeColor;
            extra(b.observed, ['baseColor', 'eyeColor', 'darkness', 'source'], 'observed.');
            if (filled(eye) && !GenoData.data().eyes.includes(eye)) { out.push(`eyeColor: ${short(eye)}`); delete b.observed.eyeColor; }
            if (filled(b.observed.darkness)) {
                const read = this._darknessWord(b.observed.darkness);
                if (read === null) { out.push(`darkness: ${short(b.observed.darkness)}`); b.observed.darkness = 'none'; } else b.observed.darkness = read;
            }
        }
        if (filled(b.status)) {
            const status = this.nameKey(short(b.status));
            if (this.STATUSES.includes(status)) b.status = status; else out.push(`status: ${short(b.status)}`);
        }
        if (filled(b.inbreedingGen)) {
            const gen = typeof b.inbreedingGen === 'object' ? NaN : Number(b.inbreedingGen);
            if (Number.isInteger(gen) && Math.max(gen, 0) === gen) b.inbreedingGen = gen; else { out.push(`inbreedingGen: ${short(b.inbreedingGen)}`); delete b.inbreedingGen; }
        }
        return out;
    },

    /** 濃さ欄の言葉（none・sf・df）。大文字・全角でも読む。読めなければ null */
    _darknessWord(value) {
        const word = this.nameKey(value);
        return word === '' ? 'none' : ['none', 'sf', 'df'].includes(word) ? word : null;
    },

    /**
     * JSON の個体を足す。登録済みで中身の違う個体は、数と版（versions: 番号 → 聞いたときの updatedAt）を返すだけで替えない。
     * mode 'update' は、利用者に聞いた個体（agreed = 前の答えの versions）だけを替える。聞いたあとに別の窓で直されたものは替えずに、もう一度 changed に数える
     */
    async importJSON(jsonString, mode = 'merge', agreed = {}) {
        try {
            const imported = JSON.parse(jsonString);
            if (!imported || !imported.birds || !Array.isArray(imported.birds)) {
                return { success: false, error: uiText('import_invalid') };
            }
            // 個体の記録として読めないものがあれば、何番目かを知らせて1羽も足さない（以前はプログラムの英語のエラーが出た）
            const isRecord = v => !!v && typeof v === 'object' && !Array.isArray(v);
            const words = ['name', 'code', 'lineage', 'notes', 'birthDate', 'phenotype'], isPlain = v => v === null || typeof v !== 'object';
            const bad = imported.birds.findIndex(b => !isRecord(b) || !isRecord(b.genotype) || !['male', 'female', 'unknown'].includes(b.sex) || !words.every(k => isPlain(b[k]))
                || (b.observed && (!isRecord(b.observed) || !Object.values(b.observed).every(isPlain))));
            if (bad >= 0) return { success: false, error: `${uiText('import_invalid')} (birds #${bad + 1})` };
            // ID は文字列にそろえる（数字のままだと、画面から渡る ID と一致せず、編集も削除もできない）。同じファイルの中の重複は、先のものだけ読む
            const text = v => (v === null || v === undefined || v === '' ? null : typeof v === 'object' ? v : String(v)), inFile = new Set();
            const badBirths = [], laterBirths = [];
            const repeated = [], ignored = [], twoNames = [], albsNames = Object.fromEntries(Object.keys(ALBS_ELSEWHERE).map(n => [this.nameKey(n), true]));
            imported.birds = imported.birds.filter(b => {
                const unused = this._unusedFields(b);
                if (unused.length) ignored.push(`${b.name || b.code || b.id || '?'} (${unused.join(', ')})`);
                b.id = text(b.id) || this.generateId();
                words.forEach(k => { if (typeof b[k] === 'number' || typeof b[k] === 'boolean') b[k] = String(b[k]); });   // 数字の名前は検索で落ちる
                if (b.observed?.baseColor) b.observed.baseColor = String(b.observed.baseColor);
                if (isRecord(b.pedigree)) Object.keys(b.pedigree).forEach(k => { b.pedigree[k] = text(b.pedigree[k]); });
                ['sire', 'dam'].forEach(side => { if (isRecord(b[side])) b[side].id = text(b[side].id); else if (b[side]) b[side] = text(b[side]); });
                if (inFile.has(b.id)) { repeated.push(birdTag(b)); return false; }
                inFile.add(b.id);
                if (!b.observed && typeof b.phenotype === 'string' && albsNames[this.nameKey(b.phenotype)]) twoNames.push(`${birdTag(b)} (${b.phenotype})`);
                const born = this.parseDate(b.birthDate);
                if (b.birthDate && !born) badBirths.push(birdTag(b));
                if (this.isLater(born)) laterBirths.push(birdTag(b));
                if (b.birthDate) b.birthDate = born;
                if (!this.isAway(b)) delete b.status;
                // 見本や手で書いたファイルには日時が無い。無いままだと、あとで直しても家系図が「登録で変わった」と気づけない
                if (!b.updatedAt) b.updatedAt = b.createdAt || new Date().toISOString();
                return true;
            });
            const ids = new Set(imported.birds.map(b => b.id)), key = this.STORAGE_KEY;
            const known = mode === 'replace' ? [] : (this.load()?.birds || []).filter(b => ids.has(b.id)).map(b => this._shape(b));
            let answers;
            const left = this._readGone(imported.gone), whole = left.filter(g => g.genotype);   // 消した個体の控えの遺伝子型も、同じ読み方を通す
            try { answers = await this._askRecords([...imported.birds.map(bird => ({ do: 'import', bird: this._shape(bird) })), ...known.map(bird => ({ do: 'import', bird })), ...whole.map(bird => ({ do: 'import', bird }))]); }
            catch (e) { return { success: false, error: askFailure(e) }; }
            if (key !== this.STORAGE_KEY) return { success: false, error: T.error };   // 待つ間にモードが替わった
            const unreadable = [], clashing = [];
            imported.birds.forEach((bird, i) => { this._take(bird, answers[i]); if (answers[i].clash) clashing.push(birdTag(bird)); if (answers[i].unreadable.length) unreadable.push(`${bird.name} (${answers[i].unreadable.join(', ')})`); });
            const registered = new Map(known.map((b, i) => [b.id, this._take(b, answers[imported.birds.length + i])]));
            const currentData = this.load() || { birds: [], breedingResults: [], version: this.VERSION };

            whole.forEach((g, i) => { const { record } = answers[imported.birds.length + known.length + i]; g.genotype = record.genotype; g.observed = record.observed; });
            if (left.length) imported.gone = Object.fromEntries(left.map(g => [g.id, g])); else delete imported.gone;
            this._ownOnly(imported);   // 登録と同じ形にして比べる（前の版の控えは、祖先と親の名前の写しを持つ）
            const loops = this._breakLoops(imported.birds, ids);
            const familyMaps = imported.familyMaps;
            delete imported.familyMaps;
            if (mode === 'replace') {
                imported.version = this.VERSION;
                this.save(imported);
                return { success: true, count: imported.birds.length, mode: 'replace', repeated, ignored, twoNames, clashing, unreadable, loops, badBirths, laterBirths };
            } else {
                const existingIds = new Set(currentData.birds.map(b => b.id));
                const updating = mode === 'update', newBirds = updating ? [] : imported.birds.filter(b => !existingIds.has(b.id));
                // 登録済みの個体: 中身が違うものは changed に数え、mode が 'update' のときだけファイルの中身に替える
                const same = (a, b) => { const c = ({ updatedAt, createdAt, ...rest }) => JSON.stringify(Object.entries(rest).sort()); return c(a) === c(b); };
                const incoming = new Map(imported.birds.filter(b => existingIds.has(b.id)).map(b => [b.id, b]));
                // 祖先の欄は、たどれる分まで広げて比べる: 親を登録から消すと、祖先が子の記録へ移る（子は直していないのに「中身が違う」と出ていた）
                const spread = birds => { const by = this._byId(birds); return b => ({ ...b, pedigree: this._pedigreeOf(b.pedigree, by) }); }, wasFull = spread([...currentData.birds, ...Object.values(currentData.gone || {})]), nowFull = spread([...imported.birds, ...left]);
                const changed = currentData.birds.filter(b => incoming.has(b.id) && registered.has(b.id) && !same(registered.get(b.id), incoming.get(b.id)) && !same(wasFull(registered.get(b.id)), nowFull(incoming.get(b.id))))
                    .map(b => b.id).filter(id => !updating || id in agreed);
                const old = new Map(currentData.birds.map(b => [b.id, b])), version = id => old.get(id).updatedAt || '';
                const swap = new Set(updating ? changed.filter(id => agreed[id] === version(id)) : []), open = changed.filter(id => !swap.has(id)), newer = open.filter(id => (old.get(id).updatedAt || '') > (incoming.get(id).updatedAt || ''));
                const shown = new Map([...swap].map(id => [id, this._pedigreeOf(old.get(id).pedigree, old)]));
                currentData.birds = [...currentData.birds.map(b => (swap.has(b.id) ? incoming.get(b.id) : b)), ...newBirds];
                swap.forEach(id => { if (old.get(id).sex !== incoming.get(id).sex) this._swapMovedParents(currentData.birds, id); });
                shown.forEach((was, id) => this._correctGone(currentData, was, this._pedigreeOf(incoming.get(id).pedigree, this._byId(currentData.birds)), false));
                this._breakLoops(currentData.birds, new Set([...swap, ...newBirds.map(b => b.id)])).forEach(name => { if (!loops.includes(name)) loops.push(name); });
                if (!updating && left.length) currentData.gone = { ...Object.fromEntries(left.map(g => [g.id, g])), ...(currentData.gone || {}) };
                // 控えで使ったコードの番号も使用済みにする（消した個体のコードを、別の個体に付け直さない）
                const used = isRecord(imported.settings?.lastNumber) ? imported.settings.lastNumber : {}, last = currentData.settings?.lastNumber || {};
                if (!updating && Object.keys(used).length) currentData.settings = { ...(currentData.settings || {}), lastNumber: { ...last, ...Object.fromEntries(Object.entries(used).map(([k, n]) => [k, Math.max(Number(last[k]) || 0, Number(n) || 0)])) } };
                if (!updating && Array.isArray(imported.breedingResults)) {
                    const existingResultIds = new Set((currentData.breedingResults || []).map(r => r.id));
                    const newResults = imported.breedingResults.filter(r => !existingResultIds.has(r.id));
                    currentData.breedingResults = [...(currentData.breedingResults || []), ...newResults];
                }
                if (!this.save(currentData)) return { success: false, error: uiText('storage_full') };
                return { success: true, count: newBirds.length, touched: [...newBirds.map(b => b.id), ...swap], ...(updating ? {} : this.addFamilyMaps(familyMaps)), mode, existing: incoming.size, replaced: swap.size, changed: open.length, versions: Object.fromEntries(open.map(id => [id, version(id)])),
                    changedNames: open.map(id => birdTag(old.get(id))), newer: newer.length, repeated, ignored, twoNames, clashing, unreadable, loops, badBirths, laterBirths };
            }
        } catch (e) {
            // 読めない理由は、利用者に分かる文で返す（プログラムの英語は出さない）
            console.warn('importJSON:', e);
            return { success: false, error: uiText('import_invalid') };
        }
    },

    /** CSV を行と欄に分ける。引用符・欄の中の改行・BOM・区切り（, ; タブ。Excel は地域で変わる）を読む */
    parseCSV(text) {
        const src = String(text).replace(/^\uFEFF/, ''), head = src.split(/\r?\n/, 1)[0];
        const sep = [',', ';', '\t'].sort((a, b) => head.split(b).length - head.split(a).length)[0];
        const rows = [[]];
        let cell = '', quoted = false;
        for (let i = 0; i < src.length; i++) {
            const c = src[i];
            if (quoted) {
                if (c === '"' && src[i + 1] === '"') { cell += '"'; i++; }
                else if (c === '"') quoted = false;
                else cell += c;
            } else if (c === '"' && cell === '') quoted = true;
            else if (c === sep) { rows[rows.length - 1].push(cell); cell = ''; }
            else if (c === '\n' || c === '\r') {
                if (c === '\r' && src[i + 1] === '\n') i++;
                rows[rows.length - 1].push(cell); cell = ''; rows.push([]);
            } else cell += c;
        }
        rows[rows.length - 1].push(cell);
        return rows;
    },

    /**
     * CSV の個体を足す（見本の CSV と、同じ言語で書き出した CSV を読む）。遺伝子型の欄は無いので、全座位を「不明」として記録する。
     * 登録済みの ID の行は足さない。名前・性別・羽色のどれかが読めない行は足さずに、行の番号を返す
     */
    async importCSV(text) {
        const T = window.T || {}, rows = this.parseCSV(text);
        const names = { id: 'id', name: 'name', code: 'code', sex: 'sex', birthdate: 'birthDate', lineage: 'lineage', basecolor: 'colour', phenotype: 'colour', eyecolor: 'eyeColor', darkness: 'darkness', notes: 'notes' };
        // 見出し・性別・羽色の言葉は、名前と同じ読み方（nameKey）で照らす: 全角・半角カナ・絵文字の印（♂️）・空白の違いで、行を落とさない
        const lower = v => this.nameKey(v), spelled = table => Object.fromEntries(Object.entries(table).map(([k, v]) => [lower(k), v]));
        [['name', 'name'], ['code', 'code'], ['sex', 'sex'], ['birth_date', 'birthDate'], ['lineage', 'lineage'], ['reg_color', 'colour'], ['notes', 'notes']].forEach(([key, field]) => { if (T[key]) names[lower(T[key])] = field; });
        // どの言語の画面で書き出した表でも読む: 見出し・性別・羽色の名前は、全言語のもの（いまの言語を優先）
        const words = typeof CSV_WORDS === 'undefined' ? { columns: {}, sexes: {} } : CSV_WORDS;
        Object.entries(words.columns).forEach(([label, field]) => { label = lower(label); if (!names[label]) names[label] = field; });
        const colourKeys = spelled(LABEL_TO_KEY), albsNames = spelled(ALBS_ELSEWHERE);
        const own = (table, k) => (Object.prototype.hasOwnProperty.call(table, k) ? table[k] : undefined);   // 表の値が「constructor」などでも、組み込みの名前に当てない
        const columns = rows[0].map(h => own(names, lower(h)) || null);
        const ignoredColumns = rows[0].filter((h, k) => !columns[k] && h.trim() !== '' && rows.slice(1).some(cells => (cells[k] || '').trim() !== '')).map(h => h.trim().slice(0, 30));
        if (!['name', 'sex', 'colour'].every(c => columns.includes(c))) return { success: false, error: uiText('import_invalid') };
        const sexes = { ...spelled(words.sexes), male: 'male', m: 'male', '♂': 'male', [lower(T.male)]: 'male', female: 'female', f: 'female', '♀': 'female', [lower(T.female)]: 'female' };
        const loci = Object.keys((GenoData.data() || {}).loci || {}), skipped = [], badDates = [], laterBirths = [], badDarkness = [], badEyes = [], sameIds = [], twoNames = [], touched = [], eyes = GenoData.data().eyes;
        let count = 0, existing = 0;
        const read = rows.slice(1).map((cells, i) => {
            if (cells.every(c => c.trim() === '')) return null;
            const row = { line: i + 2 };
            columns.forEach((c, k) => { if (c && !row[c]) row[c] = (cells[k] || '').trim().replace(/(^|[;\t\r\n])'(?='*[=+\-@\t\r])/g, '$1'); });
            row.darknessRead = this._darknessWord(row.darkness || ''); row.eyeRead = eyes.find(e => e === lower(row.eyeColor || ''));
            const sex = own(sexes, lower(row.sex));
            if (own(albsNames, lower(row.colour))) twoNames.push(`${row.name} (${row.colour})`);
            const colour = own(COLOR_MASTER, row.colour) ? row.colour : own(colourKeys, lower(row.colour));
            return { row, sex, colour, kind: row.name && sex && colour ? [sex, colour, row.darknessRead].join(' ') : '' };
        }).filter(Boolean);
        // 記録は性別・羽色・濃さ欄だけで決まるので、組ごとに1回だけサーバーに聞く
        const kinds = new Map(read.filter(r => r.kind).map(r => [r.kind, { sex: r.sex, known: {}, unknown: loci, colour: r.colour, darkness: r.row.darknessRead ?? 'none' }])), records = {}, key = this.STORAGE_KEY;
        try { (await this.recordsFromForm([...kinds.values()])).forEach((r, i) => { records[[...kinds.keys()][i]] = r; }); }
        catch (e) { return { success: false, error: askFailure(e) }; }
        if (key !== this.STORAGE_KEY) return { success: false, error: T.error };   // 待つ間にモードが替わった: 別の登録へ入れない
        const data = this.withSnapshot(() => {
            const d = this.load() || { version: this.VERSION, birds: [], breedingResults: [] }, before = new Set(d.birds.map(b => b.id)), ids = new Set(before);
            // ID の無い行: 取り込む前の登録に、同じ個体が居れば登録済み。コードがあれば名前・コード・性別、無ければコードのほかの全部の欄（コードは登録のときに付く）で見る
            // 同じファイルの同じ行どうしは、別の個体として足す
            const face = (b, coded) => JSON.stringify([b.name || '', b.sex, ...(coded ? [b.code || ''] : ['', b.lineage || '', b.notes || '', b.birthDate || '', b.observed?.baseColor || '', columns.includes('darkness') ? b.observed?.darkness || 'none' : '', columns.includes('eyeColor') ? b.observed?.eyeColor || '' : ''])]);
            const faces = new Map();   // 同じ中身の個体の数（同じ中身の兄弟3羽のうち、登録に居るのが1羽なら、足りない2羽を足す）
            d.birds.forEach(b => [face(b, true), face(b, false)].forEach(f => faces.set(f, (faces.get(f) || 0) + 1)));
            const met = f => { const n = faces.get(f) || 0; if (n) faces.set(f, n - 1); return n > 0; };
            read.forEach(({ row, sex, kind }) => {
                if (row.id && ids.has(row.id)) { if (before.has(row.id)) existing++; else sameIds.push(row.line); return; }
                const record = JSON.parse(JSON.stringify(own(records, kind) || { error: true }));
                if (record.error) { skipped.push(row.line); return; }
                if (row.eyeRead) record.observed.eyeColor = row.eyeRead; else if (row.eyeColor) badEyes.push(row.line);
                if (record.darknessRefused || row.darknessRead === null) badDarkness.push(row.line);
                const birthDate = this.parseDate(row.birthDate);
                if (!row.id && met(face({ ...row, sex, birthDate, observed: record.observed }, !!row.code))) { existing++; return; }
                if (row.birthDate && !birthDate) badDates.push(row.line);   // 読めない日・古すぎる年
                if (this.isLater(birthDate)) laterBirths.push(row.name);
                const bird = this._newRecord({ name: row.name, code: row.code, sex, lineage: row.lineage, notes: row.notes,
                    birthDate,
                    genotype: record.genotype, observed: record.observed }, row.id || this.generateId());
                d.birds.push(bird); ids.add(bird.id); touched.push(bird.id); count++;
            });
            return d;
        });
        if (count && !this.save(data)) return { success: false, error: T.storage_full };
        return { success: true, count, touched, skipped, existing, badDates, laterBirths, badDarkness, badEyes, sameIds, twoNames, ignoredColumns };
    },

    /** 表の生年月日を YYYY-MM-DD にする。年が先のもの・点で区切った日.月.年・どちらが日か決まるものだけを読み、決まらない（3/4/2024）・無い日付・古すぎる年は空 */
    parseDate(value) {
        const s = String(value || '').trim();
        let m = /^(\d{4})\s*[-/.年]\s*(\d{1,2})\s*[-/.月]\s*(\d{1,2})\s*日?(?:[ T].*)?$/.exec(s), y, mo, d;
        if (m) [y, mo, d] = m.slice(1).map(Number);
        else if ((m = /^(\d{1,2})([-/.])(\d{1,2})\2(\d{4})$/.exec(s))) {
            const a = Number(m[1]), b = Number(m[3]);
            y = Number(m[4]);
            if (m[2] === '.' || a > 12 || a === b) [d, mo] = [a, b];
            else if (b > 12) [mo, d] = [a, b];
        }
        if (!y || !mo || !d) return '';
        const real = new Date(Date.UTC(y, mo - 1, d));
        if (real.getUTCMonth() !== mo - 1 || real.getUTCDate() !== d) return '';
        const day = real.toISOString().slice(0, 10);
        return day >= this.OLDEST_BIRTH ? day : '';
    },

    /** この端末の今日より後の日か。日付の遅れた端末もあるので、取り込みでは消さずに知らせる（以前は、正しい生年月日まで空になった） */
    isLater(day) { return !!day && day > PedigreeGenerator.localDate(new Date()); },

    clear() {
        localStorage.removeItem(this.STORAGE_KEY);
        this.init();
    },

    /** デモの登録を、最初の状態に戻す。戻せたら true（つながらないときは、いまの登録のまま） */
    async resetDemoData() {
        if (this._currentMode !== 'demo') return false;
        let birds;
        try { birds = await (this.ready = whileAsking(this.demoBirds())); } catch (e) { showToast(askFailure(e), 'error'); return false; }
        this._store(this.STORAGE_KEY_DEMO, { version: this.VERSION, birds, breedingResults: [], settings: { defaultLineage: '', codePrefix: 'DEMO' } });
        return true;
    },

    getStats() {
        const birds = this.getAllBirds();
        const males = birds.filter(b => b.sex === 'male').length;
        const females = birds.filter(b => b.sex === 'female').length;
        const lineages = [...new Set(birds.map(b => b.lineage).filter(l => l))];
        return { totalBirds: birds.length, males, females, lineages };
    }
};

BirdDB._claim();
BirdDB.init();
