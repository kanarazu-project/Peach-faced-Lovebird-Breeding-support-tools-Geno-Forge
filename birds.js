/**
 * Agapornis Gene-Forge v7.0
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
 * - inferObservedFromPhenotype を COLOR_MASTER 参照に変更（SSOT）
 */

/** 個体の呼び名（名前とコード）。同じ名前の個体を見分けられるようにする */
const birdTag = b => (b.code ? `${b.name || ''} (${b.code})`.trim() : b.name || b.id);

const BirdDB = {
    STORAGE_KEY_USER: 'geneforge_birds_user',
    STORAGE_KEY_DEMO: 'geneforge_birds_demo',
    MODE_KEY: 'geneforge_mode',
    // 7.3.16: デモの羽色を遺伝子型から導き、家系推定の練習用の個体に「全座位不明」を持たせた。版を上げて、保存済みのデモを作り直す
    VERSION: '8.0',
    
    _currentMode: 'user',
    _initialized: false,

    get STORAGE_KEY() {
        return this._currentMode === 'demo' ? this.STORAGE_KEY_DEMO : this.STORAGE_KEY_USER;
    },

    // ========================================
    // モード管理
    // ========================================

    isReady() {
        return this._initialized;
    },

    getMode() {
        return this._currentMode;
    },

    setMode(mode) {
        if (mode !== 'demo' && mode !== 'user') {
            console.error('Invalid mode:', mode);
            return;
        }

        this._currentMode = mode;
        this._rememberMode(mode);
        this._migrateStored();

        if (mode === 'demo') {
            const demoData = this.load();
            if (!demoData || !demoData.birds || demoData.birds.length === 0) {
                this.initDemoData();
            }
        }

        this.updateModeUI();

        if (typeof refreshBirdList === 'function') refreshBirdList();
        if (typeof refreshDBSelectors === 'function') refreshDBSelectors();
        if (typeof refreshHealthSelectors === 'function') refreshHealthSelectors();

        // v7.3.20: FamilyMapにモード変更を通知（キャッシュクリア）
        if (typeof FamilyMap !== 'undefined' && FamilyMap.onModeChange) {
            FamilyMap.onModeChange(mode);
        }

        console.log('[BirdDB] Mode switched to:', mode);
    },

    setModeFromFamilyMap(mode) {
        if (mode !== 'demo' && mode !== 'user') return;
        this._currentMode = mode;
        this._rememberMode(mode);
        this._migrateStored();
        
        if (mode === 'demo') {
            const demoData = this.load();
            if (!demoData || !demoData.birds || demoData.birds.length === 0) {
                this.initDemoData();
            }
        }
        
        this.updateModeUI();
        if (typeof refreshBirdList === 'function') refreshBirdList();
        if (typeof refreshDBSelectors === 'function') refreshDBSelectors();
        if (typeof refreshHealthSelectors === 'function') refreshHealthSelectors();
    },

    updateModeUI() {
        const demoBtn = document.getElementById('modeBtnDemo');
        const userBtn = document.getElementById('modeBtnUser');
        
        if (demoBtn && userBtn) {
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
        try { localStorage.setItem('geneforge_probe', '1'); localStorage.removeItem('geneforge_probe'); return true; } catch (e) { return false; }
    },

    init() {
        const savedMode = this._savedMode();
        if (savedMode === 'demo' || savedMode === 'user') {
            this._currentMode = savedMode;
        }

        if (!this.load()) {
            this.save({
                version: this.VERSION,
                birds: [],
                breedingResults: [],
                settings: {
                    defaultLineage: '',
                    codePrefix: this._currentMode === 'demo' ? 'DEMO' : 'GF'
                }
            });
        } else this._migrateStored();

        if (this._currentMode === 'demo') {
            const demoData = this.load();
            if (!demoData?.birds || demoData.birds.length === 0) {
                this.initDemoData();
            }
        }

        this.updateModeUI();
        this._initialized = true;

        console.log('[BirdDB] Initialized, mode:', this._currentMode, ', birds:', this.getAllBirds().length);

        return this;
    },

    /**
     * 古い版の保存データを、いまの形に直す。開いたときと、モードを切り替えたときに呼ぶ
     * （以前は開いたときのモードだけを直していて、デモで開いてから利用者に切り替えると、父と娘の組が F = 0% と出た）
     */
    _migrateStored() {
        const data = this.load();
        if (data && data.version !== this.VERSION) {
            // v7.3.12: デモモードではバージョン変更時にデータを再生成。利用者がデモに足した個体（generateId の ID）は残す
            if (this._currentMode === 'demo') {
                console.log('[BirdDB] Version changed, regenerating demo data');
                const added = (data.birds || []).filter(b => b && /^(demo|bird)_\d{13}_/.test(b.id)).map(b => this._migrateOne(b));
                this.initDemoData(added);
            } else {
                // ユーザーモードでは移行のみ
                data.version = this.VERSION;
                if (data.birds) {
                    data.birds = data.birds.filter(Boolean).map(bird => this._migrateOne(bird));
                }
                this.save(data);
            }
        }
    },

    initDemoData(added = []) {
        try {
            const demoBirds = this.generateDemoBirds();
            if (!demoBirds || demoBirds.length === 0) {
                console.error('[BirdDB] generateDemoBirds returned empty array');
                return;
            }
            const data = {
                version: this.VERSION,
                birds: [...demoBirds, ...added],
                breedingResults: [],
                settings: {
                    defaultLineage: '',
                    codePrefix: 'DEMO'
                }
            };

            localStorage.setItem(this.STORAGE_KEY_DEMO, JSON.stringify(data));
            console.log('[BirdDB] Demo data initialized:', demoBirds.length, 'birds');
        } catch (e) {
            console.error('[BirdDB] Failed to init demo data:', e);
            if (typeof showToast === 'function') showToast(T.storage_full, 'error');
        }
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
        // colorKey は物語の上での呼び名（遺伝子型と食い違うものがあった）。記録の羽色は遺伝子型から導く（登録画面と同じ observedFromGenotype）。
        // 以前は colorKey をそのまま羽色にしていて、72 羽のうち 26 羽で羽色が遺伝子型と合わず、8 種類は色の定義に無い名前だった
        const createBird = (id, name, sex, colorKey, genotype, pedigree = null, generation = 0, lineage = 'Demo A') => {
            const isMale = sex === 'male';
            const derived = this.observedFromGenotype(genotype, sex);
            const flat = {};
            Object.keys((GenoData.data() || {}).loci || {}).forEach(l => { flat[l] = this.locusGenotype(genotype, l, sex); });

            return {
                id: id,
                name: name,
                code: id.toUpperCase().replace('_', ''),
                sex: sex,
                birthDate: `202${generation}-01-01`,
                sire: null,
                dam: null,
                lineage: lineage,
                observed: {
                    baseColor: derived.baseColor,
                    eyeColor: derived.eyeColor,
                    darkness: derived.darkness
                },
                genotype: genotype,
                pedigree: pedigree || this.createEmptyPedigree(),
                phase: genotype.Z_linked ? 'v7_haplotype' : 'independent',
                phenotype: this.calculatePhenotype(flat, sex, derived.baseColor ? derived : null),
                inbreedingGen: generation > 0 ? generation - 1 : 0,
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
        const george = createBird('g0_m1', 'George', 'male', 'green', {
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
        const helen = createBird('g0_f1', 'Helen', 'female', 'lutino', {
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
        const ivan = createBird('g0_m2', 'Ivan', 'male', 'turquoise', {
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
        const julia = createBird('g0_f2', 'Julia', 'female', 'opaline_aqua', {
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
        const kevin = createBird('g0_m3', 'Kevin', 'male', 'aqua_dark', {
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
        const laura = createBird('g0_f3', 'Laura', 'female', 'cinnamon_green', {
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
        const martin = createBird('g0_m4', 'Martin', 'male', 'pied_rec_seagreen', {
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
        const nancy = createBird('g0_f4', 'Nancy', 'female', 'violet_aqua', {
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
        const adam = createBird('g1_m1', 'Adam', 'male', 'aqua', {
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
        const beth = createBird('g1_f1', 'Beth', 'female', 'opaline_seagreen', {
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
        const chris = createBird('g1_m2', 'Chris', 'male', 'cinnamon_aqua', {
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
        const diana = createBird('g1_f2', 'Diana', 'female', 'seagreen', {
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
        const eric = createBird('g2_m1', 'Eric', 'male', 'opaline_seagreen', {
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
        const fiona = createBird('g2_f1', 'Fiona', 'female', 'cinnamon_seagreen', {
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
        const oscar = createBird('g3_01', 'Oscar', 'male', 'opaline_cinnamon_seagreen', {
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
        const penny = createBird('g3_02', 'Penny', 'female', 'creamino_seagreen', {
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
        const quinn = createBird('g3_03', 'Quinn', 'male', 'seagreen_dark', {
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
        const rose = createBird('g3_04', 'Rose', 'female', 'opaline_turquoise', {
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
        const sam = createBird('g3_05', 'Sam', 'male', 'cinnamon_aqua', {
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
        const tara = createBird('g3_06', 'Tara', 'female', 'opaline_seagreen_dark', {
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
        const uma = createBird('g3_07', 'Uma', 'female', 'violet_seagreen', {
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
        const victor = createBird('g3_08', 'Victor', 'male', 'opaline_aqua', {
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
        const wendy = createBird('g3_09', 'Wendy', 'female', 'pied_rec_seagreen', {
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
        const xavier = createBird('g3_10', 'Xavier', 'male', 'turquoise', {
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
        const aaron = createBird('b0_m1', 'Aaron', 'male', 'dilute_green', {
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
        const bella = createBird('b0_f1', 'Bella', 'female', 'dilute_aqua', {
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
        const carl = createBird('b0_m2', 'Carl', 'male', 'fallow_pale_green', {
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
        const daisy = createBird('b0_f2', 'Daisy', 'female', 'fallow_pale_turquoise', {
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
        const edward = createBird('b0_m3', 'Edward', 'male', 'edged_green', {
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
        const flora = createBird('b0_f3', 'Flora', 'female', 'edged_aqua', {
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
        const gary = createBird('b0_m4', 'Gary', 'male', 'orangeface_green', {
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
        const holly = createBird('b0_f4', 'Holly', 'female', 'pale_headed_aqua', {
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
        const ian = createBird('b1_m1', 'Ian', 'male', 'dilute_aqua', {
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
        const jane = createBird('b1_f1', 'Jane', 'female', 'fallow_seagreen', {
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
        const kyle = createBird('b1_m2', 'Kyle', 'male', 'edged_aqua', {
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
        const lisa = createBird('b1_f2', 'Lisa', 'female', 'orangeface_pale_headed_aqua', {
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
        const mike = createBird('b2_m1', 'Mike', 'male', 'dilute_fallow_seagreen', {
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
        const nina = createBird('b2_f1', 'Nina', 'female', 'edged_aqua', {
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
        const andy = createBird('b3_01', 'Andy', 'male', 'dilute_seagreen', {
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
        const bonnie = createBird('b3_02', 'Bonnie', 'female', 'fallow_aqua', {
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
        const cody = createBird('b3_03', 'Cody', 'male', 'edged_seagreen', {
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
        const dawn = createBird('b3_04', 'Dawn', 'female', 'dilute_aqua', {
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
        const ethan = createBird('b3_05', 'Ethan', 'male', 'seagreen', {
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
        const grace = createBird('b3_06', 'Grace', 'female', 'orangeface_aqua', {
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
        const henry = createBird('b3_07', 'Henry', 'male', 'seagreen', {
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
        const iris = createBird('b3_08', 'Iris', 'female', 'pale_headed_seagreen', {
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
        const jake = createBird('b3_09', 'Jake', 'male', 'aqua', {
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
        const kate = createBird('b3_10', 'Kate', 'female', 'fallow_bronze_aqua', {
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
            // 遺伝子型は家系推定で推論する。全座位を「不明」として記録する（以前は空の記録で、交配計算が「入力どおりの旧い記録」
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
                phase: 'unknown',  // 推論対象
                phenotype: (typeof keyToLabel === 'function') ? keyToLabel(colorKey) : ((typeof COLOR_LABELS !== 'undefined' && COLOR_LABELS[colorKey]) || colorKey),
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

    /**
     * v7.3.22: 個体のpedigreeを辿って家系図データを自動構築
     * @param {string} birdId - 起点となる個体ID（子または親）
     * @param {string[]} siblingIds - 同じ親を持つ兄弟のID配列（オプション）
     * @returns {Object} FamilyMap用データ構造
     */
    autoPopulatePedigree(birdId, siblingIds = null) {
        const birds = this.getAllBirds();
        const findBird = (id) => birds.find(b => b.id === id);

        const toBirdData = (id) => {
            const bird = findBird(id);
            if (!bird) return null;
            return {
                id: bird.id,
                dbId: bird.id,
                dbUpdated: bird.updatedAt || '',
                name: bird.name,
                sex: bird.sex,
                phenotype: bird.observed || {},
                genotype: bird.genotype || {},
                fromDB: true
            };
        };

        const startBird = findBird(birdId);
        if (!startBird) {
            console.warn(`[BirdDB] Bird not found: ${birdId}`);
            return null;
        }

        // pedigreeから親・祖父母・曾祖父母を辿る
        const ped = startBird.pedigree || {};

        // 親を取得
        const sireId = ped.sire;
        const damId = ped.dam;
        const sire = findBird(sireId);
        const dam = findBird(damId);

        // 祖父母を取得（親のpedigreeから）
        const sirePed = sire?.pedigree || {};
        const damPed = dam?.pedigree || {};

        // 曾祖父母を取得（祖父母のpedigreeから）
        const sireSire = findBird(sirePed.sire);
        const sireDam = findBird(sirePed.dam);
        const damSire = findBird(damPed.sire);
        const damDam = findBird(damPed.dam);

        const sireSirePed = sireSire?.pedigree || {};
        const sireDamPed = sireDam?.pedigree || {};
        const damSirePed = damSire?.pedigree || {};
        const damDamPed = damDam?.pedigree || {};

        // 兄弟姉妹（同じ親を持つ個体）を自動検索
        let offspringIds = siblingIds;
        if (!offspringIds && sireId && damId) {
            offspringIds = birds
                .filter(b => b.pedigree && b.pedigree.sire === sireId && b.pedigree.dam === damId)
                .map(b => b.id);
        }
        if (!offspringIds) {
            offspringIds = [birdId];
        }

        const familyName = startBird.lineage || startBird.name || '';

        return {
            name: familyName,
            savedAt: new Date().toISOString(),
            // 曾祖父母
            sire_sire_sire: toBirdData(sireSirePed.sire),
            sire_sire_dam: toBirdData(sireSirePed.dam),
            sire_dam_sire: toBirdData(sireDamPed.sire),
            sire_dam_dam: toBirdData(sireDamPed.dam),
            dam_sire_sire: toBirdData(damSirePed.sire),
            dam_sire_dam: toBirdData(damSirePed.dam),
            dam_dam_sire: toBirdData(damDamPed.sire),
            dam_dam_dam: toBirdData(damDamPed.dam),
            // 祖父母
            sire_sire: toBirdData(sirePed.sire),
            sire_dam: toBirdData(sirePed.dam),
            dam_sire: toBirdData(damPed.sire),
            dam_dam: toBirdData(damPed.dam),
            // 父母
            sire: toBirdData(sireId),
            dam: toBirdData(damId),
            // 子（兄弟姉妹）
            offspring: offspringIds.map(id => toBirdData(id)).filter(b => b !== null),
        };
    },

    createEmptyPedigree() {
        return {
            sire: null, dam: null,
            sire_sire: null, sire_dam: null, dam_sire: null, dam_dam: null,
            sire_sire_sire: null, sire_sire_dam: null, sire_dam_sire: null, sire_dam_dam: null,
            dam_sire_sire: null, dam_sire_dam: null, dam_dam_sire: null, dam_dam_dam: null
        };
    },

    buildPedigreeFromParents(sireId, damId) {
        const pedigree = this.createEmptyPedigree();
        
        pedigree.sire = sireId || null;
        pedigree.dam = damId || null;
        
        if (sireId) {
            const sire = this.getBird(sireId);
            if (sire && sire.pedigree) {
                pedigree.sire_sire = sire.pedigree.sire || null;
                pedigree.sire_dam = sire.pedigree.dam || null;
                pedigree.sire_sire_sire = sire.pedigree.sire_sire || null;
                pedigree.sire_sire_dam = sire.pedigree.sire_dam || null;
                pedigree.sire_dam_sire = sire.pedigree.dam_sire || null;
                pedigree.sire_dam_dam = sire.pedigree.dam_dam || null;
            }
        }
        
        if (damId) {
            const dam = this.getBird(damId);
            if (dam && dam.pedigree) {
                pedigree.dam_sire = dam.pedigree.sire || null;
                pedigree.dam_dam = dam.pedigree.dam || null;
                pedigree.dam_sire_sire = dam.pedigree.sire_sire || null;
                pedigree.dam_sire_dam = dam.pedigree.sire_dam || null;
                pedigree.dam_dam_sire = dam.pedigree.dam_sire || null;
                pedigree.dam_dam_dam = dam.pedigree.dam_dam || null;
            }
        }
        
        return pedigree;
    },

    /**
     * 血統欄を、登録済みの親の記録と合わせる: 親の記録に父母が書いてあればその写しを、無ければ手で入力した値（entered）を使う
     * （以前は編集のたびに親の ID だけから作り直していて、手で入力した祖父母が消えた）
     */
    mergePedigree(entered) {
        const e = { ...this.createEmptyPedigree(), ...(entered || {}) }, derived = this.buildPedigreeFromParents(e.sire, e.dam);
        const out = { ...e };
        const parentOf = k => k.slice(0, k.lastIndexOf('_'));
        // 祖父母 → 曾祖父母の順。親の記録の祖先が入力と違えば、入力のその先の祖先は別の個体のものなので使わない
        Object.keys(derived).filter(k => k.includes('_')).sort((a, b) => a.split('_').length - b.split('_').length).forEach(k => {
            const p = parentOf(k);
            out[k] = derived[k] || (e[p] === out[p] ? e[k] : null) || null;
        });
        return out;
    },

    /** 父（母）が別の個体に替わったら、前の父（母）につながる祖先を外す。不明だった父（母）が分かっただけなら、手で入力した祖先は残す */
    dropReplacedParent(pedigree, previous) {
        const out = { ...pedigree };
        ['sire', 'dam'].filter(side => (previous || {})[side] && previous[side] !== (out[side] || null)).forEach(side => {
            Object.keys(out).filter(k => k.startsWith(side + '_')).forEach(k => { out[k] = null; });
        });
        return out;
    },

    /**
     * 個体 id の血統が before → after に変わったとき、子孫の血統欄にある写しも直す。
     * 直すのは、直す前の値の写しだった欄と、after に値がある欄。それ以外の値（子孫に手で入力した祖先）は残す
     */
    _propagatePedigree(birds, id, before, after) {
        const paths = Object.keys(this.createEmptyPedigree());
        birds.filter(b => b.id !== id && b.pedigree).forEach(b => {
            const p = { ...b.pedigree };
            paths.filter(at => p[at] === id).forEach(at => paths.filter(k => paths.includes(at + '_' + k)).forEach(k => {
                const field = at + '_' + k, was = (before || {})[k] || null, now = (after || {})[k] || null;
                p[field] = now || ((p[field] || null) === was ? null : p[field]);
            }));
            b.pedigree = p;
        });
    },

    /** 直せない1羽があっても、ほかの個体の移行は続ける */
    _migrateOne(bird) {
        try { return this.migrateBird(bird); } catch (e) { console.warn('[BirdDB] not migrated:', bird.id, e.message); return bird; }
    },

    migrateBird(bird) {
        if (!bird.genotype || typeof bird.genotype !== 'object') bird.genotype = {};
        // 親は ID・名前・コードだけ持つ。7.3 までの記録は親の記録を丸ごと写していて、世代ごとに倍になり、12世代で保存容量を使い切った
        ['sire', 'dam'].forEach(side => { const p = bird[side]; if (p && typeof p === 'object') bird[side] = { id: p.id ?? null, name: p.name || '', code: p.code || '' }; });
        if (!bird.observed) {
            bird.observed = this.inferObservedFromPhenotype(bird.phenotype, bird.genotype);
        }
        // 保存済みの記録の修復: ダークが「不明」なのに濃さ欄が sf / df の個体は、以前の登録画面が色名から書き込んだもの。申告なしに戻す
        const unknownList = bird.genotype && bird.genotype[(GenoData.data() || {}).recordUnknownLoci];
        if (Array.isArray(unknownList) && unknownList.includes('dark') && bird.observed && ['sf', 'df'].includes(bird.observed.darkness)) {
            bird.observed.darkness = 'none';
        }

        if (!bird.pedigree) {
            bird.pedigree = this.createEmptyPedigree();
            if (bird.sire?.id || bird.dam?.id) {
                bird.pedigree.sire = bird.sire?.id || null;
                bird.pedigree.dam = bird.dam?.id || null;
            }
        }

        // v7.0: 連鎖遺伝子座のハプロタイプ形式への移行。「不明」の一覧を持つ記録は新しい形式なので作り直さない
        // （以前は作り直して全座位を野生型で埋め、不明の一覧を消していた: 書き出し → 読み込みで「不明」が「野生型」に変わった）
        if (!bird.genotype.Z_linked && !Array.isArray(bird.genotype[(GenoData.data() || {}).recordUnknownLoci])) {
            bird.genotype = this.migrateGenotypeToV7(bird.genotype, bird.sex, bird.observed?.baseColor);
        }
        this.migratePhaseAndKeys(bird);
        bird.genotype = this.alignLinkedLoci(bird.genotype, bird.sex);

        return bird;
    },

    /**
     * v7.3.15: 登録画面は羽色の欄を持たず、羽色の記録（observed.baseColor）に常に green を入れていた。
     * 記録が green で、遺伝子型から導いた色が green でない個体は、その green は入力ではなく既定値なので、遺伝子型から導き直す。
     * （遺伝子型がグリーンの見た目の個体と、green 以外の羽色が記録された個体は変えない）
     */
    migrateDefaultedColour(bird) {
        const o = bird.observed;
        if (!o || o.source || o.baseColor !== 'green' || !bird.genotype) return bird;
        const derived = this.observedFromGenotype(bird.genotype, bird.sex);
        if (derived.baseColor !== 'green') {
            bird.observed = derived;
            bird.phenotype = this.calculatePhenotype(bird.genotype, bird.sex, bird.observed);
        }
        return bird;
    },

    /**
     * v7.3.14: 記録の正規化（何度走らせても同じ結果）
     * 1. 登録画面の欄のキー（op・cin・vio など）で保存された値を座位キーへ移す
     * 2. 旧形式から変換した記録（_legacy あり）の相の印を、ヘテロの座位の数で付け直す（2座位以上なら未確定）
     * 3. 旧い登録画面の相（bird.phase が cis_〜 / trans_〜）は、Z 上のヘテロがちょうど2座位のオスに限って
     *    ハプロタイプへ反映し、確定とする（3座位以上は cis / trans だけでは並べ方が決まらないので未確定のまま）
     */
    migratePhaseAndKeys(bird) {
        const g = bird.genotype || (bird.genotype = {});
        this.migrateDefaultedColour(bird);
        const uiKeys = (GenoData.data() || {}).uiKeys || {};
        for (const [key, locus] of Object.entries(uiKeys)) {
            if (key === locus || g[key] === undefined) continue;
            if (!g[locus] || GenoData.isWild(locus, g[locus])) g[locus] = GenoData.canonical(locus, g[key]);
            delete g[key];
        }
        if (!g._legacy) return bird;
        for (const group of Object.keys(this.HAPLOTYPE_FIELDS)) {
            const { pairs } = this.linkedPairs({ ...g, [this.PHASE_FLAGS[group]]: undefined }, group, bird.sex);
            if (pairs[0] && pairs[0].length === 1) continue;
            g[this.PHASE_FLAGS[group]] = pairs.filter(p => p[0] !== p[1]).length < 2;
        }
        const legacyPhase = typeof bird.phase === 'string' ? bird.phase : '';
        const wantCis = legacyPhase.startsWith('cis_'), wantTrans = legacyPhase.startsWith('trans_');
        if ((wantCis || wantTrans) && bird.sex === 'male' && g.phase_known === false) {
            const group = 'Z_linked';
            const loci = GenoData.linkageLoci(group);
            const { pairs } = this.linkedPairs(g, group, bird.sex);
            const het = pairs.filter(p => p[0] !== p[1]).length;
            if (het === 2) {
                const wild = l => (GenoData.alleles(l, GenoData.wildGenotype(l, 'male')) || [])[0];
                const arr = GenoData.phaseArrangements(group, pairs);
                const idx = arr.findIndex(a => {
                    const onFirst = loci.filter(l => a.haps[0][l] !== wild(l)).length;
                    const onSecond = loci.filter(l => a.haps[1][l] !== wild(l)).length;
                    return wantCis ? (onFirst === 0 || onSecond === 0) : (onFirst > 0 && onSecond > 0);
                });
                if (idx >= 0) {
                    const [f1, f2] = this.HAPLOTYPE_FIELDS[group];
                    g[group] = { [f1]: arr[idx].haps[0], [f2]: arr[idx].haps[1] };
                    g[this.PHASE_FLAGS[group]] = true;
                }
            }
        }
        return bird;
    },

    /**
     * 記録で遺伝子型が「不明」の座位の一覧（欄の名前は GENOTYPE_DATA.recordUnknownLoci）。
     * 欄が無い旧い記録は null（入力しなかった座位が野生型で保存されていて、確かめた野生型と区別できない）。
     */
    unknownLoci(bird) {
        const key = (GenoData.data() || {}).recordUnknownLoci;
        const list = key && bird && bird.genotype ? bird.genotype[key] : null;
        return Array.isArray(list) ? list : null;
    },

    /**
     * 記録が「不明」でも、羽色の見た目から確定する座位（ルチノーの INO など。PEDIGREE_DATA.known。genetics.php が判定）を、
     * その遺伝子型で読んだ個体（写し。記録は変えない）。交配計算と同じ読み方。繁殖計画と健康評価が使う。
     * 以前は羽色だけで登録したルチノーの雌雄を、計画は「1世代では出ない」、健康評価は「INO どうしではない」と扱っていた
     */
    withSeenLoci(bird) {
        const unknown = this.unknownLoci(bird) || [];
        if (!unknown.length || typeof PedigreeGenerator === 'undefined') return bird;
        const seen = unknown.map(l => [l, PedigreeGenerator.knownGenotype(bird.observed || {}, l, bird.sex)]).filter(([, g]) => g);
        return seen.length ? this._readAs(bird, seen) : bird;
    },

    /** 「不明」の座位を、渡した遺伝子型 [[座位, 遺伝子型], …] で読んだ個体（写し。記録は変えない） */
    _readAs(bird, seen) {
        const unknown = this.unknownLoci(bird) || [], isHet = (l, g) => { const a = GenoData.alleles(l, g) || []; return a.length === 2 && a[0] !== a[1]; };
        const genotype = { ...bird.genotype, ...Object.fromEntries(seen),
            [GenoData.data().recordUnknownLoci]: unknown.filter(l => !seen.some(([s]) => s === l)) };
        // ハプロタイプを持つ記録は、そちらが優先して読まれるので、そろえる
        Object.entries(this.HAPLOTYPE_FIELDS).filter(([group, [first]]) => genotype[group] && genotype[group][first]).forEach(([group, fields]) => {
            const mine = seen.filter(([l]) => GenoData.linkageGroupOf(l) === group);
            const alleles = i => Object.fromEntries(mine.map(([l, g]) => [l, GenoData.alleles(l, g)[i]]));
            genotype[group] = { ...genotype[group] };
            fields.forEach((field, i) => { if (genotype[group][field]) genotype[group][field] = { ...genotype[group][field], ...alleles(i) }; });
            // 読んだ座位がヘテロで、同じ組のほかの座位もヘテロ: どちらの染色体にあるかは分からない
            if (mine.some(([l, g]) => isHet(l, g)) && GenoData.linkageLoci(group).filter(l => isHet(l, this.locusGenotype(genotype, l, bird.sex))).length > 1) genotype[this.PHASE_FLAGS[group]] = false;
        });
        return { ...bird, genotype };
    },

    /**
     * 繁殖計画が確率の計算に使う読み方。交配計算（genetics.php の fillUnknownFromColour）と同じ: 「不明」の座位は、羽色の名前どおりに読む
     * （ダークグリーンならダーク1因子、ドミナントパイドなら1因子）。読んだ座位は readAsNamed。もう一方の読み方とも取れる色
     * （colourLookalikes）で記録からどちらとも決まらなければ、readings に2通りを等しい重みで持つ。
     * 以前は、因子の数が決まらない座位を野生型と読み、見えている色を「出ない」と答えていた
     */
    calcView(bird) {
        const seen = this.withSeenLoci(bird), unknown = this.unknownLoci(seen) || [], colour = bird.observed?.baseColor;
        const named = unknown.length && colour ? GenoData.colorGenotype(colour, bird.sex) : null;
        if (!named) return seen;
        const wild = l => GenoData.wildGenotype(l, bird.sex), value = (reading, l) => GenoData.canonical(l, reading[l] || wild(l));
        const other = (GenoData.data().colourLookalikes || {})[colour], both = other ? [named, { ...named, ...other }] : [named];
        const fits = both.filter(r => Object.keys(other || {}).every(l => unknown.includes(l) || this.recordedGenotype(seen, l) === value(r, l)));
        const readings = fits.length ? fits : [named];
        const loci = unknown.filter(l => readings.some(r => !GenoData.isWild(l, value(r, l))));
        if (!loci.length) return seen;
        const views = readings.map(r => this._readAs(seen, loci.map(l => [l, value(r, l)])));
        return { ...views[0], readAsNamed: loci, ...(views.length > 1 ? { readings: views } : {}) };
    },

    /**
     * 記録に書かれている座位の遺伝子型（正規の表記）。書かれていない・「不明」の座位は ''（野生型と読み替えない）。
     * 欄名・ハプロタイプ・旧形式の読み方は locusGenotype と同じ。家系図の入力欄と血統書が使う
     */
    recordedGenotype(bird, locus) {
        const g = (bird && bird.genotype) || {}, d = GenoData.data() || {};
        if ((this.unknownLoci(bird) || []).includes(locus)) return '';
        const group = GenoData.linkageGroupOf(locus), store = group ? g[group] : null;
        const keys = [locus, ...[d.uiKeys, d.plannerSlrKeys].flatMap(m => Object.keys(m || {}).filter(k => m[k] === locus))];
        const written = keys.some(k => g[k] || (g._legacy || {})[k]) || (store && Object.values(store).some(h => h && h[locus]));
        return written ? this.locusGenotype(g, locus, bird.sex) : '';
    },

    /**
     * 登録画面の入力から記録を作る。known は座位 → 遺伝子型（入力した座位だけ）、unknown は「不明」の座位。
     * 不明の座位は野生型を仮に入れ、一覧に残す（記録を読む側は一覧で見分ける）。
     * 羽色: colour を選んだならそれ（記録した遺伝子型と合わなければ reg_color_conflict）。選ばなければ遺伝子型から導く
     * （不明の座位があると導けないので reg_color_required）。
     * @return {{genotype, observed}|{error}}
     */
    recordFromForm(known, unknown, sex, colour) {
        const d = GenoData.data() || {};
        const s = sex === 'female' ? 'female' : 'male';
        const loci = Object.keys(d.loci || {});
        const genotype = {};
        for (const [locus, value] of Object.entries(known || {})) genotype[locus] = GenoData.canonical(locus, value);
        const list = [...new Set((unknown || []).filter(l => loci.includes(l)))];
        list.forEach(l => { genotype[l] = GenoData.wildGenotype(l, s); });
        genotype[d.recordUnknownLoci] = list;
        if (!colour) {
            if (list.length) return { error: 'reg_color_required' };
            return { genotype, observed: this.observedFromGenotype(genotype, s) };
        }
        const def = (typeof COLOR_MASTER !== 'undefined' && COLOR_MASTER[colour]) || null;
        const byColour = GenoData.colorGenotype(colour, s);
        if (!def || !byColour) return { error: 'reg_color_conflict' };
        // 羽色の遺伝子型（隠れたスプリットなし）に、記録した座位を重ねても同じ羽色なら合っている（スプリットは見た目を変えない）。
        // 羽色がもう一方の読み方とも取れるとき（GENOTYPE_DATA.colourLookalikes: ダーク1因子のグリーン ↔ バイオレット1因子のグリーン）は、
        // 記録したダーク・バイオレットがその読み方と合い、ほかの座位が羽色と合っていれば合っている
        const overlay = (extra) => {
            const flat = {};
            loci.forEach(l => { flat[l] = (extra || {})[l] || byColour[l] || GenoData.wildGenotype(l, s); });
            Object.keys(known || {}).forEach(l => { flat[l] = genotype[l]; });
            return flat;
        };
        let flat = overlay(null);
        if (this.colorKeyOf(flat) !== colour) {
            const reading = (d.colourLookalikes || {})[colour];
            if (!reading) return { error: 'reg_color_conflict' };
            const others = { ...flat };
            Object.keys(reading).forEach(l => { others[l] = byColour[l] || GenoData.wildGenotype(l, s); });
            const agrees = Object.keys(reading).every(l => !Object.prototype.hasOwnProperty.call(known || {}, l) || genotype[l] === GenoData.canonical(l, reading[l]));
            if (!agrees || this.colorKeyOf(others) !== colour) return { error: 'reg_color_conflict' };
            flat = overlay(reading);
        }
        return {
            genotype,
            // 濃さ欄（sf / df）は「利用者がダークの因子数を申告した」印。ダークを遺伝子型で入力したときだけ書く。ダークが不明なら 'none'
            // （以前は色名から書き込み、ダークグリーンで登録した個体の「ダーク1因子かバイオレット1因子か」の紛れの扱いが外れていた）
            observed: { baseColor: colour, eyeColor: def.eye || 'black',
                darkness: Object.prototype.hasOwnProperty.call(known || {}, 'dark') ? ((d.darknessByDark || {})[flat.dark] || 'none') : 'none', source: 'input' }
        };
    },

    /**
     * 連鎖する座位の、座位の欄をハプロタイプに合わせる（欄が無い座位は足さない）。食い違ったままだと、
     * この画面（locusGenotype）はハプロタイプを、PHP（recordLocusGenotype）は座位の欄を読み、同じ個体の計算結果が画面で変わる
     */
    alignLinkedLoci(genotype, sex) {
        const out = { ...genotype }, unknown = out[(GenoData.data() || {}).recordUnknownLoci] || [];
        Object.keys(this.HAPLOTYPE_FIELDS).filter(g => out[g] && out[g][this.HAPLOTYPE_FIELDS[g][0]]).forEach(g => {
            (GenoData.linkageLoci(g) || []).filter(l => out[l] && !unknown.includes(l)).forEach(l => { out[l] = this.locusGenotype(out, l, sex); });
        });
        return out;
    },

    /** 記録のハプロタイプの欄名（連鎖する組 → [1本目, 2本目]）と、相の確定の印 */
    HAPLOTYPE_FIELDS: { Z_linked: ['Z1', 'Z2'], autosomal_1: ['chr1', 'chr2'] },
    PHASE_FLAGS: { Z_linked: 'phase_known', autosomal_1: 'phase_known_autosomal_1' },

    /**
     * 記録から座位の遺伝子型（正規の表記）を読む。連鎖する座位はハプロタイプを優先し、
     * 無ければ登録画面の欄のキー（op・cin など）、座位キー、繁殖計画の伴性キー、旧形式の _legacy の順に探す。無ければ野生型。
     */
    locusGenotype(genotype, locus, sex) {
        const g = genotype || {};
        const hemi = !!(GenoData.locus(locus) || {}).sexLinked && sex === 'female';
        const wild = (GenoData.alleles(locus, GenoData.wildGenotype(locus, 'male')) || [])[0];
        const group = GenoData.linkageGroupOf(locus);
        const [f1, f2] = group ? this.HAPLOTYPE_FIELDS[group] : [];
        const store = group ? g[group] : null;
        if (store && store[f1]) {
            const a1 = store[f1][locus] || wild;
            const alleles = hemi ? [a1] : [a1, (store[f2] && store[f2][locus]) || wild];
            return GenoData.fromAlleles(locus, alleles) || GenoData.wildGenotype(locus, sex);
        }
        const uiKeys = (GenoData.data() || {}).uiKeys || {};
        const slrKeys = (GenoData.data() || {}).plannerSlrKeys || {};
        const keys = [...Object.keys(uiKeys).filter(k => uiKeys[k] === locus && k !== locus), locus,
                      ...Object.keys(slrKeys).filter(k => slrKeys[k] === locus && k !== locus)];
        const legacy = g._legacy || {};
        const raw = keys.map(k => g[k]).find(v => v) || keys.map(k => legacy[k]).find(v => v);
        return GenoData.canonical(locus, raw || GenoData.wildGenotype(locus, sex));
    },

    /**
     * 個体の遺伝子型の短い表示（健康チェックの親の一覧など）: 野生型でない座位の遺伝子型を、正本の座位の順に / でつなぐ。
     * 全座位が野生型と記録されていれば WT。「不明」の座位は数えて ?N を付け、遺伝子型の記録が無い個体は ?（野生型と言い切らない）。
     * 以前は座位の並びを手で書いていて、バイオレット・ダイリュート・エッジド・オレンジフェイス・ペールヘッドの変異を持つ個体が WT と出ていた
     */
    shortGenotype(bird) {
        const g = (bird && bird.genotype) || {};
        if (!Object.keys(g).length) return '?';
        const unknown = this.unknownLoci(bird) || [];
        const parts = Object.keys((GenoData.data() || {}).loci || {})
            .filter(l => !unknown.includes(l))
            .map(l => [l, this.locusGenotype(g, l, bird.sex)])
            .filter(([l, v]) => !GenoData.isWild(l, v))
            .map(([, v]) => v);
        if (unknown.length) return (parts.length ? parts.join('/') + ' ' : '') + '?' + unknown.length;
        return parts.length ? parts.join('/') : 'WT';
    },

    /**
     * 連鎖する組のアレルの組（座位の順に [アレル, アレル]、伴性のメスは [アレル]）と、相が確定しているか。
     * ハプロタイプがあれば相の印（無ければ確定）に従い、無ければヘテロが2座位以上のとき未確定。
     */
    linkedPairs(genotype, group, sex) {
        const g = genotype || {};
        const loci = GenoData.linkageLoci(group) || [];
        const hemi = loci.length > 0 && !!(GenoData.locus(loci[0]) || {}).sexLinked && sex === 'female';
        const pairs = loci.map(l => {
            const a = GenoData.alleles(l, this.locusGenotype(g, l, sex)) || [];
            return hemi ? [a[0]] : [a[0], a.length > 1 ? a[1] : a[0]];
        });
        if (hemi) return { pairs, known: true };
        const store = g[group], f1 = this.HAPLOTYPE_FIELDS[group][0];
        const hetCount = pairs.filter(p => p[0] !== p[1]).length;
        const known = (store && store[f1]) ? g[this.PHASE_FLAGS[group]] !== false : hetCount < 2;
        if (store && store[f1]) {
            // ハプロタイプの向きをそのまま残す（1本目のアレルを先に）
            const [, f2] = this.HAPLOTYPE_FIELDS[group];
            const wild = l => (GenoData.alleles(l, GenoData.wildGenotype(l, 'male')) || [])[0];
            return { pairs: loci.map(l => [store[f1][l] || wild(l), (store[f2] && store[f2][l]) || wild(l)]), known };
        }
        return { pairs, known };
    },

    /**
     * 座位ごとの遺伝子型が入った genotype に、連鎖する組のハプロタイプと相の印を書き込む。
     * choices[組] は GenoData.phaseArrangements の番号（相を選んだとき）か null（不明）。並べ方が1通りなら確定。
     */
    applyPhase(genotype, sex, choices = {}) {
        for (const group of Object.keys(this.HAPLOTYPE_FIELDS)) {
            const loci = GenoData.linkageLoci(group);
            if (!loci) continue;
            const base = { ...genotype };
            delete base[group];
            const { pairs } = this.linkedPairs(base, group, sex);
            const [f1, f2] = this.HAPLOTYPE_FIELDS[group];
            if (pairs[0] && pairs[0].length === 1) {
                genotype[group] = { [f1]: Object.fromEntries(loci.map((l, i) => [l, pairs[i][0]])), [f2]: null };
                genotype[this.PHASE_FLAGS[group]] = true;
                continue;
            }
            const arr = GenoData.phaseArrangements(group, pairs);
            const choice = choices[group];
            const pick = (choice !== null && choice !== undefined && arr[choice]) ? arr[choice] : arr[0];
            genotype[group] = { [f1]: pick.haps[0], [f2]: pick.haps[1] };
            genotype[this.PHASE_FLAGS[group]] = arr.length === 1 || !!arr[choice];
        }
        return genotype;
    },

    /** 相の並べ方の表示（各染色体が持つ変異アレル。無ければ +） */
    phaseArrangementLabel(group, arrangement) {
        const loci = GenoData.linkageLoci(group) || [];
        const wild = l => (GenoData.alleles(l, GenoData.wildGenotype(l, 'male')) || [])[0];
        // 変異アレルの多い染色体を先に書く（cis は「a·b / +」、trans は「a / b」）
        return arrangement.haps
            .map(h => loci.filter(l => h[l] !== wild(l)).map(l => h[l]))
            .sort((x, y) => y.length - x.length)
            .map(mut => (mut.length ? mut.join('·') : '+'))
            .join(' / ');
    },

    /**
     * v7.0: 遺伝型をハプロタイプベース形式に変換
     * @param {Object} oldGenotype - 旧形式の遺伝型
     * @param {string} sex - 'male' | 'female'
     * @param {string} baseColor - 表現型（相の推論に使用）
     * @returns {Object} 新形式の遺伝型
     */
    migrateGenotypeToV7(oldGenotype, sex, baseColor) {
        const isMale = sex === 'male';

        // 旧形式の値 → アレルの組（SSOT: GENOTYPE_DATA で引く。変異アレルを a1 に置き、伴性メスは a2 なし）
        const wildAlleleOf = (locusKey) => (GenoData.alleles(locusKey, GenoData.wildGenotype(locusKey, 'male')) || [])[0];
        const toPair = (locusKey, value) => {
            const hemizygous = !!(GenoData.locus(locusKey) || {}).sexLinked && !isMale;
            const alleles = GenoData.alleles(locusKey, value)
                || GenoData.alleles(locusKey, GenoData.wildGenotype(locusKey, hemizygous ? 'female' : 'male')) || [];
            const w = wildAlleleOf(locusKey);
            const ordered = (alleles.length === 2 && alleles[0] === w && alleles[1] !== w) ? [alleles[1], alleles[0]] : alleles;
            return { a1: ordered[0], a2: ordered.length === 2 ? ordered[1] : null };
        };

        // 旧い記録の値は、座位キー（opaline・pied_rec など）でも、登録画面の欄のキー（op・pi など。GENOTYPE_DATA.uiKeys）でも読む。
        // （以前は欄のキーだけを読み、座位キーで書かれた記録の変異を野生型に落としていた）
        const uiKeys = (GenoData.data() || {}).uiKeys || {};
        const oldValue = (locusKey) => {
            if (oldGenotype[locusKey] !== undefined && oldGenotype[locusKey] !== null && oldGenotype[locusKey] !== '') return oldGenotype[locusKey];
            const key = Object.keys(uiKeys).find(k => uiKeys[k] === locusKey && oldGenotype[k]);
            return key ? oldGenotype[key] : undefined;
        };

        // Z連鎖座位
        const cin = toPair('cinnamon', oldValue('cinnamon'));
        const ino = toPair('ino', oldValue('ino'));
        const op = toPair('opaline', oldValue('opaline'));

        // 常染色体連鎖座位
        const dark = toPair('dark', oldValue('dark'));
        const parblue = toPair('parblue', oldValue('parblue'));

        // 相の推論（表現型から）
        // Lacewing (cinnamon + ino) → cin-ino は Cis
        const isLacewing = baseColor && (
            baseColor.includes('lacewing') ||
            (baseColor.includes('cinnamon') && baseColor.includes('ino'))
        );

        // ハプロタイプ構築
        // デフォルト: 変異アレルをZ1に配置
        // 相が推論可能な場合はそれに従う
        let Z_linked;
        if (isMale) {
            Z_linked = {
                Z1: { cinnamon: cin.a1, ino: ino.a1, opaline: op.a1 },
                Z2: { cinnamon: cin.a2, ino: ino.a2, opaline: op.a2 }
            };
        } else {
            Z_linked = {
                Z1: { cinnamon: cin.a1, ino: ino.a1, opaline: op.a1 },
                Z2: null
            };
        }

        const autosomal_1 = {
            chr1: { dark: dark.a1, parblue: parblue.a1 },
            chr2: { dark: dark.a2, parblue: parblue.a2 }
        };

        // 相の確定状態を記録（旧形式は相を持たないので、ヘテロの座位が2つ以上ある組は未確定。繁殖計画は並べ方の平均を使う）
        const isHet = pair => !!pair.a2 && pair.a1 !== pair.a2;
        const zHet = [cin, ino, op].filter(isHet).length;
        const aHet = [dark, parblue].filter(isHet).length;

        const phaseKnown = isLacewing || zHet < 2;
        const phaseKnownAutosomal1 = aHet < 2;

        // 新形式の遺伝型を構築
        // 独立座位は旧形式を維持（キー名を正規化）
        // 独立座位（連鎖する組に入らない座位すべて。値が無い座位だけ野生型）
        const linkedLoci = new Set(Object.keys(this.HAPLOTYPE_FIELDS).flatMap(group => GenoData.linkageLoci(group) || []));
        const independent = {};
        for (const locusKey of Object.keys((GenoData.data() || {}).loci || {})) {
            if (linkedLoci.has(locusKey)) continue;
            const v = oldValue(locusKey);
            independent[locusKey] = v ? (GenoData.canonical(locusKey, v) || v) : GenoData.wildGenotype(locusKey);
        }

        return {
            ...independent,

            // Z染色体連鎖グループ（v7新形式）
            Z_linked: Z_linked,

            // 常染色体連鎖グループ（v7新形式）
            autosomal_1: autosomal_1,

            // 相の確定状態
            phase_known: phaseKnown,
            phase_known_autosomal_1: phaseKnownAutosomal1,

            // 後方互換性のため旧キーも維持（読み取り専用）
            _legacy: {
                parblue: oldGenotype.parblue,
                ino: oldGenotype.ino,
                op: oldGenotype.op,
                cin: oldGenotype.cin,
                dark: oldGenotype.dark,
                vio: oldGenotype.vio,
                fl: oldGenotype.fl,
                dil: oldGenotype.dil,
                pi: oldGenotype.pi
            }
        };
    },

    /**
     * 表現型文字列から観察情報を推定（SSOT: COLOR_MASTER使用）
     * COLOR_MASTERが利用可能な場合、ja/en両方の名前でマッチング
     */
    inferObservedFromPhenotype(phenotype, genotype) {
        // 羽色名から決められなければ baseColor は空（不明）のまま返す。グリーンとみなさない
        const observed = { baseColor: '', eyeColor: 'black', darkness: 'none' };
        if (!phenotype) return observed;

        const p = phenotype.toLowerCase();

        // SSOT: COLOR_MASTERからマッチング（利用可能な場合）
        if (typeof COLOR_MASTER !== 'undefined') {
            // 長い名前を先にチェック（部分一致対策）
            const sortedKeys = Object.keys(COLOR_MASTER).sort((a, b) => {
                const aLen = Math.max((COLOR_MASTER[a].ja || '').length, (COLOR_MASTER[a].en || '').length);
                const bLen = Math.max((COLOR_MASTER[b].ja || '').length, (COLOR_MASTER[b].en || '').length);
                return bLen - aLen;
            });

            for (const key of sortedKeys) {
                const def = COLOR_MASTER[key];
                const jaName = (def.ja || '').toLowerCase();
                const enName = (def.en || '').toLowerCase();
                if ((jaName && p.includes(jaName)) || (enName && p.includes(enName))) {
                    observed.baseColor = key;
                    observed.eyeColor = def.eye || 'black';
                    // ダーク因子の推定
                    const dark = (def.genotype || {}).dark;
                    if (dark) observed.darkness = ((GenoData.data() || {}).darknessByDark || {})[GenoData.canonical('dark', dark)] || observed.darkness;
                    break;
                }
            }
        }
        // COLOR_MASTER が無いときの色名の写しは持たない（SSOT: 色の定義は genetics.php → COLOR_MASTER だけ）

        // ダーク因子の追加判定
        if (p.includes('df') || p.includes('double')) { observed.darkness = 'df'; }
        else if (p.includes('sf') || p.includes('single')) { observed.darkness = 'sf'; }

        return observed;
    },

    /**
     * まとめて読むあいだ、保存データの読み直し（JSON の解析）を1回にする。fn の中は読むだけにする（同じ記録を使い回すため）。
     * 繁殖計画は個体を何千回も引くので、毎回読み直すと画面が8秒固まっていた
     */
    withSnapshot(fn) {
        if (this._snapshot) return fn();
        this._snapshot = this.load();
        try { return fn(); } finally { this._snapshot = null; }
    },

    load() {
        if (this._snapshot) return this._snapshot;
        let raw = null;
        try {
            raw = localStorage.getItem(this.STORAGE_KEY);
            const data = raw ? JSON.parse(raw) : null;
            if (data && !Array.isArray(data.birds)) throw new Error('no birds list');
            return data;
        } catch (e) {
            console.error('BirdDB load error:', e);
            if (raw) this.keepBroken(this.STORAGE_KEY, raw);
            return null;
        }
    },

    /** 読めない保存データは、空で上書きする前に、元の文字列を別の名前で残す。知らせは画面の用意ができてから app.js が出す */
    brokenKeys: [],
    keepBroken(key, raw) {
        const kept = key + '_broken';
        try {
            const before = localStorage.getItem(kept);
            const name = before && before !== raw ? `${kept}_${Date.now()}` : kept;
            localStorage.setItem(name, raw);
            if (!this.brokenKeys.includes(name)) this.brokenKeys.push(name);
        } catch (e) { console.error('BirdDB: could not keep the unreadable data:', e); }
    },

    save(data) {
        try {
            localStorage.setItem(this.STORAGE_KEY, JSON.stringify(data));
            this._revision = (this._revision || 0) + 1;   // 計画・健康評価の結果が、いまの登録と合っているかの目印
            return true;
        } catch (e) {
            console.error('BirdDB save error:', e);
            if (typeof showToast === 'function') showToast(window.T?.storage_full || 'Could not save', 'error');
            return false;
        }
    },

    generateId() {
        const prefix = this._currentMode === 'demo' ? 'demo_' : 'bird_';
        return prefix + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    },

    generateCode(sex) {
        const data = this.load();
        const prefix = this._currentMode === 'demo' ? 'DEMO' : (data?.settings?.codePrefix || 'GF');
        const year = new Date().getFullYear().toString().slice(-2);
        const sexCode = sex === 'male' ? 'M' : 'F';
        // その年の番号の最大の次（以前は羽数 + 1 で、1羽消したあとの登録が、残っている個体と同じコードになった）
        const head = prefix + year, used = (data?.birds || []).flatMap(b => [b.code, b.sire?.code, b.dam?.code]).filter(c => typeof c === 'string' && c.startsWith(head));   // 消した親のコードは、子の記録に残っている
        const numbers = used.map(c => Number((/^[MF](\d+)$/.exec(c.slice(head.length)) || [])[1]) || 0);
        return `${head}${sexCode}${String(Math.max(0, ...numbers) + 1).padStart(3, '0')}`;
    },

    getAllBirds() {
        const data = this.load();
        return data?.birds || [];
    },

    getBird(id) {
        const birds = this.getAllBirds();
        return birds.find(b => b.id === id) || null;
    },

    /** 登録に無い個体の名前とコード（子の記録に残っているもの）。無ければ null */
    keptRef(id) {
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

        const newBird = this._newRecord(bird, this.generateId());
        data.birds.push(newBird);
        return this.save(data) ? newBird : null;
    },

    /** 登録の入力から、保存する記録を作る（保存はしない） */
    _newRecord(bird, id) {
        const now = new Date().toISOString();

        // v7.0: 正しい座位名を使用。既定値は野生型（SSOT: GENOTYPE_DATA から性別に応じて引く）
        const defaultGenotype = {};
        ['parblue', 'ino', 'opaline', 'cinnamon', 'dark', 'violet', 'fallow_pale', 'dilute', 'pied_rec'].forEach(locus => {
            defaultGenotype[locus] = GenoData.wildGenotype(locus, bird.sex === 'female' ? 'female' : 'male');
        });

        // 羽色の記録: 入力があればそれを使う。無ければ遺伝子型から導く（グリーンを既定にしない）
        const observed = bird.observed || this.observedFromInput(bird, { ...defaultGenotype, ...bird.genotype });

        const given = bird.pedigree || {};
        const pedigree = this.mergePedigree({ ...given, sire: given.sire || bird.sire?.id || bird.sire || null, dam: given.dam || bird.dam?.id || bird.dam || null });

        const newBird = {
            id,
            name: bird.name || '',
            code: bird.code || this.generateCode(bird.sex),
            sex: bird.sex || 'unknown',
            birthDate: bird.birthDate || '',
            sire: bird.sire || null,
            dam: bird.dam || null,
            lineage: bird.lineage || '',
            observed: observed,
            genotype: this.alignLinkedLoci({ ...defaultGenotype, ...bird.genotype }, bird.sex),
            pedigree: pedigree,
            phase: bird.phase || 'independent',
            phenotype: bird.phenotype || '',
            inbreedingGen: bird.inbreedingGen || 0,
            notes: bird.notes || '',
            createdAt: now,
            updatedAt: now
        };

        if (!newBird.phenotype) {
            newBird.phenotype = this.calculatePhenotype(newBird.genotype, newBird.sex, newBird.observed);
        }

        return newBird;
    },

    /**
     * 遺伝子型から導いた羽色の記録 {baseColor, eyeColor, darkness, source: 'genotype'}。
     * 色の定義に無い組み合わせなら baseColor は空（不明ではなく「定義名なし」。表示名は calculatePhenotype が作る）。
     */
    observedFromGenotype(genotype, sex) {
        const flat = {};
        Object.keys((GenoData.data() || {}).loci || {}).forEach(l => { flat[l] = this.locusGenotype(genotype, l, sex); });
        const key = this.colorKeyOf(flat) || '';
        const def = (typeof COLOR_MASTER !== 'undefined' && COLOR_MASTER[key]) || {};
        return {
            baseColor: key,
            eyeColor: def.eye || 'black',
            darkness: ((GenoData.data() || {}).darknessByDark || {})[flat.dark] || 'none',
            source: 'genotype'
        };
    },

    /** 登録の入力から羽色の記録を作る。羽色の入力（baseColor）があればそれ、無ければ遺伝子型から導く */
    observedFromInput(bird, genotype) {
        if (bird.baseColor) {
            return { baseColor: bird.baseColor, eyeColor: bird.eyeColor || 'black', darkness: bird.darkness || 'none' };
        }
        return this.observedFromGenotype(genotype, bird.sex);
    },

    updateBird(id, updates) {
        const data = this.load();
        const index = data.birds.findIndex(b => b.id === id);
        if (index === -1) return null;

        // 羽色を遺伝子型から導いた個体は、遺伝子型を変えたら羽色も導き直す
        const prevObserved = data.birds[index].observed;
        if (updates.genotype && !updates.observed && !updates.baseColor && (!prevObserved || prevObserved.source === 'genotype')) {
            updates.observed = this.observedFromGenotype(updates.genotype, updates.sex || data.birds[index].sex);
        }

        if (updates.baseColor || updates.eyeColor || updates.darkness) {
            updates.observed = {
                ...data.birds[index].observed,
                baseColor: updates.baseColor || data.birds[index].observed?.baseColor,
                eyeColor: updates.eyeColor || data.birds[index].observed?.eyeColor,
                darkness: updates.darkness || data.birds[index].observed?.darkness
            };
        }

        const oldPedigree = data.birds[index].pedigree;
        if (updates.sire !== undefined || updates.dam !== undefined || updates.pedigree) {
            const old = oldPedigree || {}, given = updates.pedigree || old;
            const idOf = side => (updates[side] !== undefined ? (updates[side]?.id || updates[side] || null) : given[side] || null);
            const next = { ...given, sire: idOf('sire'), dam: idOf('dam') };
            // 血統欄を渡されなければ、替わった親につながる祖先を外す。渡されたら（登録画面）、その値が利用者の入力
            updates = { ...updates, pedigree: this.mergePedigree(updates.pedigree ? next : this.dropReplacedParent(next, old)) };
            this._propagatePedigree(data.birds, id, oldPedigree, updates.pedigree);
        }

        data.birds[index] = { ...data.birds[index], ...updates, updatedAt: new Date().toISOString() };

        if (updates.genotype || updates.observed) {
            data.birds[index].phenotype = this.calculatePhenotype(
                data.birds[index].genotype, data.birds[index].sex, data.birds[index].observed
            );
        }

        return this.save(data) ? data.birds[index] : null;
    },

    deleteBird(id) {
        const data = this.load();
        const index = data.birds.findIndex(b => b.id === id);
        if (index === -1) return false;
        // 子の記録に、いまの名前とコードを残す（登録に無くなった親を、一覧と血統書で名前で出すため）
        const { name, code } = data.birds[index];
        data.birds.forEach(b => ['sire', 'dam'].filter(side => (b.pedigree?.[side] || b[side]?.id) === id).forEach(side => { b[side] = { id, name, code }; }));
        data.birds.splice(index, 1);
        return this.save(data);
    },

    searchBirds(criteria) {
        let birds = this.getAllBirds();
        if (criteria.sex) birds = birds.filter(b => b.sex === criteria.sex);
        if (criteria.lineage) birds = birds.filter(b => b.lineage === criteria.lineage);
        if (criteria.phenotype) birds = birds.filter(b => b.phenotype?.toLowerCase().includes(criteria.phenotype.toLowerCase()));
        if (criteria.baseColor) birds = birds.filter(b => b.observed?.baseColor === criteria.baseColor);
        if (criteria.query) {
            const q = criteria.query.toLowerCase();
            birds = birds.filter(b => (b.name || '').toLowerCase().includes(q) || (b.code || '').toLowerCase().includes(q) || (b.phenotype || '').toLowerCase().includes(q)
                || (typeof getPhenotypeDisplay === 'function' && getPhenotypeDisplay(b).toLowerCase().includes(q)));
        }
        return birds;
    },

    /**
     * 個体の羽色の名前（いまの言語）。色のキーがあればその名前。定義に無い組み合わせは、保存されている名前が登録したときの言語のままなので、
     * 遺伝子型から作った名前と同じものだけ、いまの言語で作り直す（取り込んだ記録に書かれていた独自の名前は変えない）
     */
    phenotypeLabel(bird) {
        if (bird.observed?.baseColor) return this.getColorLabel(bird.observed.baseColor);
        const stored = bird.phenotype || '', data = GenoData.data() || {};
        if (!stored || !data.colorKey || !bird.genotype) return stored;
        const flat = {};
        Object.keys(data.loci || {}).forEach(l => { flat[l] = this.locusGenotype(bird.genotype, l, bird.sex); });
        const [ja, en] = ['ja', 'en'].map(l => this.composeColorName(flat, l));
        return stored === ja || stored === en ? (typeof LANG !== 'undefined' && LANG === 'ja' ? ja : en) : stored;
    },

    calculatePhenotype(geno, sex, observed) {
        // v7.3.11: SSOT - 色キーを構築してkeyToLabelで変換（ハードコード排除）
        if (observed?.baseColor) return this.getColorLabel(observed.baseColor);

        // 色キーを組み立てる（SSOT: 規則は GENOTYPE_DATA.colorKey。genetics.php が色の定義から導く）
        const rules = (GenoData.data() || {}).colorKey;
        if (!rules) return this.getColorLabel('');
        // 座位の値は locusGenotype で読む（以前は座位の欄だけを見ていて、ハプロタイプにだけ書かれたシナモンなどが色名から落ちた）
        const flat = {};
        Object.keys((GenoData.data() || {}).loci || {}).forEach(l => { flat[l] = this.locusGenotype(geno, l, sex); });
        // 1. 定義済みの色: 署名（座位ごとの見た目、LOCI の順）で正本の色キーを引く
        const key = this.colorKeyOf(flat);
        if (key) return this.getColorLabel(key);
        // 2. 定義に無い組み合わせ: PHP の generateColorName と同じ表（GENOTYPE_DATA.colorName）で名前を作る
        return this.composeColorName(flat, (typeof LANG !== 'undefined' && LANG === 'ja') ? 'ja' : 'en');
    },

    /**
     * 遺伝子型の色キー（genetics.php の AgapornisLoci::findColorKey と同じ署名で引く）。定義に無ければ null。
     * 署名は表現している座位の「座位=見た目（phenoForm）」を LOCI の順に ; でつなぐ。INO の発現時は hiddenByIno の座位を除く。
     */
    colorKeyOf(geno) {
        const d = GenoData.data() || {};
        const rules = d.colorKey, names = d.colorName;
        if (!rules || !names) return null;
        const form = locus => { const i = GenoData.info(locus, (geno || {})[locus]); return i ? i.phenoForm : null; };
        const inoExpressed = names.inoGenotypes.includes(form('ino'));
        const signature = Object.keys(d.loci)
            .filter(locus => !(inoExpressed && rules.hiddenByIno.includes(locus)))
            .map(locus => (form(locus) ? `${locus}=${form(locus)}` : null))
            .filter(Boolean).join(';');
        return rules.bySignature[signature] || null;
    },

    /**
     * 定義に無い組み合わせの色名（genetics.php の AgapornisLoci::generateColorName と同じ規則・同じ表）
     * @param {Object} geno - 座位 → 遺伝子型
     * @param {string} lang - 'ja'（部品を詰めて並べる）か 'en'（空白で区切る）
     */
    composeColorName(geno, lang = 'ja') {
        const r = (GenoData.data() || {}).colorName;
        if (!r) return '';
        const g = locus => GenoData.canonical(locus, geno[locus] || GenoData.wildGenotype(locus, 'male'));
        // 基本色はパーブルーの見た目（phenoForm）で決める。スプリット（+tq・+aq）は野生型として扱う（genetics.php と同じ）
        const parblue = (GenoData.info('parblue', g('parblue')) || {}).phenoForm || r.wildParblue;
        const isParblue = parblue !== r.wildParblue;
        const hasIno = r.inoGenotypes.includes(g('ino'));
        const names = [];
        for (const part of r.parts) {
            if (!geno[part.locus] || !part.genotypes.includes(g(part.locus))) continue;
            if (part.noIno && hasIno) continue;
            if (part.parblueOnly && !isParblue) continue;
            names.push(((isParblue && part.parblueName) ? part.parblueName : part.name)[lang]);
        }
        const cinnamonIno = hasIno && !!geno.cinnamon && r.cinnamonInoGenotypes.includes(g('cinnamon'));
        const base = hasIno
            ? (cinnamonIno ? (r.cinnamonInoNames[parblue] || r.cinnamonInoNames[r.wildParblue]) : (r.inoNames[parblue] || r.inoDefault))
            : ((r.baseNames[parblue] || {})[g('dark')] || r.baseDefault);
        names.push(base[lang]);
        return names.join(lang === 'ja' ? '' : ' ');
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
                return build(parent, side === 'sire' ? 'male' : 'female', { ...inherited, ...mine }, gen - 1, b && b[side]?.id === parent ? b[side] : null);
            };
            const parents = { sire: next('sire'), dam: next('dam') };
            if (b) return { bird: { id: b.id, name: b.name, code: b.code, sex: b.sex, phenotype: b.phenotype, observed: b.observed }, ...parents };
            return id ? { id, sex, ...(ref?.name || ref?.code ? { name: ref.name, code: ref.code } : {}), ...parents } : { blank: true, sex, ...parents };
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
     * 指定した鳥のすべての祖先IDを取得（再帰的に6世代まで）
     * @param {string} birdId - 対象の鳥ID
     * @param {Set} visited - 訪問済みID（無限ループ防止）
     * @returns {Set} 祖先IDのセット
     */
    getAllAncestorIds(birdId, visited = new Set()) {
        if (!birdId || visited.has(birdId)) return visited;
        visited.add(birdId);

        const bird = this.getBird(birdId);
        if (!bird || !bird.pedigree) return visited;

        // 直接の親
        if (bird.pedigree.sire) this.getAllAncestorIds(bird.pedigree.sire, visited);
        if (bird.pedigree.dam) this.getAllAncestorIds(bird.pedigree.dam, visited);

        // pedigreeに記録された祖先
        const ancestorFields = ['sire_sire', 'sire_dam', 'dam_sire', 'dam_dam',
            'sire_sire_sire', 'sire_sire_dam', 'sire_dam_sire', 'sire_dam_dam',
            'dam_sire_sire', 'dam_sire_dam', 'dam_dam_sire', 'dam_dam_dam'];
        for (const field of ancestorFields) {
            if (bird.pedigree[field]) visited.add(bird.pedigree[field]);
        }

        return visited;
    },

    /**
     * 指定した鳥のすべての子孫IDを取得（再帰的に6世代まで）
     * @param {string} birdId - 対象の鳥ID
     * @param {Set} visited - 訪問済みID（無限ループ防止）
     * @param {number} depth - 現在の深さ
     * @returns {Set} 子孫IDのセット
     */
    getAllDescendantIds(birdId, visited = new Set(), depth = 0) {
        if (!birdId || visited.has(birdId) || depth > 6) return visited;
        visited.add(birdId);

        const offspring = this.getOffspring(birdId);
        for (const child of offspring) {
            this.getAllDescendantIds(child.id, visited, depth + 1);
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
        return this.withSnapshot(() => Object.values(pedigree || {}).map(id => this.checkPedigreeLoop(currentBirdId, id)).find(Boolean) || null);
    },

    /** 登録済みの2羽の子の近交係数と警告の段階。計算は BreedingValidator の1か所 */
    calculateInbreedingCoefficient(sireId, damId) {
        const sire = this.getBird(sireId), dam = this.getBird(damId);
        if (!sire || !dam) return { coefficient: 0, warningLevel: { level: 'safe' } };
        const ic = this.withSnapshot(() => BreedingValidator.calcInbreedingCoefficient(this.getBird(sireId), this.getBird(damId)));
        const evaluation = BreedingValidator.evaluateInbreeding(ic);
        return {
            coefficient: ic,
            warningLevel: {
                level: evaluation.level === 'danger' ? 'critical' : evaluation.level === 'warning' ? 'high' : 'safe',
                message: evaluation.message
            }
        };
    },

    saveBreedingResult(result) {
        const data = this.load();
        const record = {
            id: 'result_' + Date.now(),
            date: new Date().toISOString(),
            sire: result.sire || null,
            dam: result.dam || null,
            offspring: result.offspring || [],
            notes: result.notes || '',
            savedAt: new Date().toISOString()
        };
        data.breedingResults = data.breedingResults || [];
        data.breedingResults.push(record);
        this.save(data);
        return record;
    },

    getBreedingResults() {
        const data = this.load();
        return data?.breedingResults || [];
    },

    exportJSON() {
        // 名前を付けて保存した家系図も控えに入れる（別の端末へ移すときに置き去りにしない）
        const maps = this.savedFamilyMaps();
        return JSON.stringify(maps.length ? { ...this.load(), familyMaps: maps } : this.load(), null, 2);
    },

    savedFamilyMaps() {
        try { const maps = JSON.parse(localStorage.getItem('familyMaps') || '[]'); return Array.isArray(maps) ? maps : []; } catch (e) { return []; }
    },

    /** 控えの家系図を足す。同じ名前のものは、いまあるほうを残す。足した数を返す */
    addFamilyMaps(maps) {
        const now = this.savedFamilyMaps(), names = new Set(now.map(m => m && m.name));
        const fresh = (Array.isArray(maps) ? maps : []).filter(m => m && typeof m === 'object' && !Array.isArray(m) && typeof m.name === 'string' && !names.has(m.name));
        if (!fresh.length) return 0;
        try { localStorage.setItem('familyMaps', JSON.stringify([...now, ...fresh])); } catch (e) { return 0; }
        return fresh.length;
    },

    /** 記録から、正本に無い表記の遺伝子型を外して返す（loci: 座位、written: 知らせに出す「座位: 値」）。以前は知らせずに野生型へ置き換えていた */
    takeUnreadable(bird) {
        const d = GenoData.data() || {}, g = bird.genotype, loci = new Set(), written = [];
        const drop = (holder, key, locus, known) => {
            const value = holder[key];
            if (value === undefined || value === null || value === '' || known(value)) return;
            loci.add(locus);
            if (!['unknown', '?'].includes(value)) written.push(`${locus}: ${typeof value === 'object' ? '…' : String(value).slice(0, 20)}`);
            delete holder[key];
        };
        const keys = { ...d.plannerSlrKeys, ...d.uiKeys, ...Object.fromEntries(Object.keys(d.loci || {}).map(l => [l, l])) };
        for (const [key, locus] of Object.entries(keys)) drop(g, key, locus, v => typeof v === 'string' && !!GenoData.info(locus, v));
        for (const group of Object.keys(this.HAPLOTYPE_FIELDS)) {
            for (const hap of Object.values(g[group] || {})) {
                if (!hap || typeof hap !== 'object') continue;
                for (const locus of GenoData.linkageLoci(group) || []) {
                    drop(hap, locus, locus, v => Object.values(GenoData.locus(locus).genotypes).some(x => x.alleles.includes(v)));
                }
            }
        }
        return { loci: [...loci], written };
    },

    /** 座位を「不明」にする。「不明」の一覧が無い記録では、野生型の座位も確かめた値か分からないので、一緒に不明にする */
    markUnknown(bird, loci) {
        const key = (GenoData.data() || {}).recordUnknownLoci;
        const open = this.unknownLoci(bird) || Object.keys(GenoData.data().loci).filter(l => GenoData.isWild(l, this.recordedGenotype(bird, l)));
        loci.forEach(l => { bird.genotype[l] = GenoData.wildGenotype(l, bird.sex); });
        bird.genotype[key] = [...new Set([...open, ...loci])];
    },

    importJSON(jsonString, mode = 'merge') {
        try {
            const imported = JSON.parse(jsonString);
            if (!imported || !imported.birds || !Array.isArray(imported.birds)) {
                return { success: false, error: window.T?.import_invalid || 'Invalid data format' };
            }
            // 個体の記録として読めないものがあれば、何番目かを知らせて1羽も足さない（以前はプログラムの英語のエラーが出た）
            const isRecord = v => !!v && typeof v === 'object' && !Array.isArray(v);
            const words = ['name', 'code', 'lineage', 'notes', 'birthDate', 'phenotype'], isPlain = v => v === null || typeof v !== 'object';
            const bad = imported.birds.findIndex(b => !isRecord(b) || !isRecord(b.genotype) || !['male', 'female', 'unknown'].includes(b.sex) || !words.every(k => isPlain(b[k]))
                || (b.observed && (!isRecord(b.observed) || !Object.values(b.observed).every(isPlain))));
            if (bad >= 0) return { success: false, error: `${window.T?.import_invalid || 'Invalid data format'} (birds #${bad + 1})` };
            // ID は文字列にそろえる（数字のままだと、画面から渡る ID と一致せず、編集も削除もできない）。同じファイルの中の重複は、先のものだけ読む
            const text = v => (v === null || v === undefined || v === '' ? null : typeof v === 'object' ? v : String(v)), inFile = new Set();
            let repeated = 0;
            imported.birds = imported.birds.filter(b => {
                b.id = text(b.id) || this.generateId();
                words.forEach(k => { if (typeof b[k] === 'number' || typeof b[k] === 'boolean') b[k] = String(b[k]); });   // 数字の名前は検索で落ちる
                if (b.observed?.baseColor) b.observed.baseColor = String(b.observed.baseColor);
                if (isRecord(b.pedigree)) Object.keys(b.pedigree).forEach(k => { b.pedigree[k] = text(b.pedigree[k]); });
                ['sire', 'dam'].forEach(side => { if (isRecord(b[side])) b[side].id = text(b[side].id); else if (b[side]) b[side] = text(b[side]); });
                if (inFile.has(b.id)) { repeated++; return false; }
                inFile.add(b.id);
                return true;
            });
            const currentData = this.load() || { birds: [], breedingResults: [], version: this.VERSION };
            const unreadable = [];
            imported.birds = imported.birds.map(bird => {
                const { loci, written } = this.takeUnreadable(bird);
                const read = this.migrateBird(bird);
                if (loci.length) this.markUnknown(read, loci);
                if (written.length) unreadable.push(`${read.name} (${written.join(', ')})`);
                return read;
            });

            const familyMaps = imported.familyMaps;
            delete imported.familyMaps;
            if (mode === 'replace') {
                imported.version = this.VERSION;
                this.save(imported);
                return { success: true, count: imported.birds.length, mode: 'replace', unreadable };
            } else {
                const existingIds = new Set(currentData.birds.map(b => b.id));
                const newBirds = imported.birds.filter(b => !existingIds.has(b.id));
                // 登録済みの個体: 中身が違うものは changed に数え、mode が 'update' のときだけファイルの中身に替える
                const same = (a, b) => { const c = ({ updatedAt, createdAt, ...rest }) => JSON.stringify(Object.entries(rest).sort()); return c(a) === c(b); };
                const incoming = new Map(imported.birds.filter(b => existingIds.has(b.id)).map(b => [b.id, b]));
                const changed = currentData.birds.filter(b => incoming.has(b.id) && !same(this.migrateBird(JSON.parse(JSON.stringify(b))), incoming.get(b.id))).map(b => b.id);
                if (mode === 'update') currentData.birds = currentData.birds.map(b => (changed.includes(b.id) ? incoming.get(b.id) : b));
                currentData.birds = [...currentData.birds, ...newBirds];
                if (Array.isArray(imported.breedingResults)) {
                    const existingResultIds = new Set((currentData.breedingResults || []).map(r => r.id));
                    const newResults = imported.breedingResults.filter(r => !existingResultIds.has(r.id));
                    currentData.breedingResults = [...(currentData.breedingResults || []), ...newResults];
                }
                if (!this.save(currentData)) return { success: false, error: window.T?.storage_full || 'Could not save' };
                return { success: true, count: newBirds.length, maps: this.addFamilyMaps(familyMaps), mode, existing: incoming.size, changed: changed.length, repeated, unreadable };
            }
        } catch (e) {
            // 読めない理由は、利用者に分かる文で返す（プログラムの英語は出さない）
            console.warn('importJSON:', e);
            return { success: false, error: window.T?.import_invalid || e.message };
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
    importCSV(text) {
        const T = window.T || {}, rows = this.parseCSV(text);
        const names = { id: 'id', name: 'name', code: 'code', sex: 'sex', birthdate: 'birthDate', lineage: 'lineage', basecolor: 'colour', phenotype: 'colour', eyecolor: 'eyeColor', darkness: 'darkness', notes: 'notes' };
        [['name', 'name'], ['code', 'code'], ['sex', 'sex'], ['birth_date', 'birthDate'], ['lineage', 'lineage'], ['reg_color', 'colour'], ['notes', 'notes']].forEach(([key, field]) => { if (T[key]) names[T[key].toLowerCase()] = field; });
        // どの言語の画面で書き出した表でも読む: 見出し・性別・羽色の名前は、全言語のもの（いまの言語を優先）
        const words = typeof CSV_WORDS === 'undefined' ? { columns: {}, sexes: {} } : CSV_WORDS;
        Object.entries(words.columns).forEach(([label, field]) => { label = label.toLowerCase(); if (!names[label]) names[label] = field; });
        const colourKeys = {};
        Object.entries(COLOR_MASTER).forEach(([key, def]) => { colourKeys[def.ja] = key; colourKeys[def.en] = key; });
        const own = (table, k) => (Object.hasOwn(table, k) ? table[k] : undefined);   // 表の値が「constructor」などでも、組み込みの名前に当てない
        const columns = rows[0].map(h => own(names, h.trim().toLowerCase()) || null);
        if (!['name', 'sex', 'colour'].every(c => columns.includes(c))) return { success: false, error: T.import_invalid || 'Invalid data format' };
        const lower = v => String(v || '').trim().toLowerCase();
        const sexes = { ...Object.fromEntries(Object.entries(words.sexes).map(([k, v]) => [lower(k), v])), male: 'male', m: 'male', '♂': 'male', [lower(T.male)]: 'male', female: 'female', f: 'female', '♀': 'female', [lower(T.female)]: 'female' };
        const loci = Object.keys((GenoData.data() || {}).loci || {}), skipped = [], badDates = [];
        let count = 0, existing = 0;
        const data = this.withSnapshot(() => {
            const d = this.load() || { version: this.VERSION, birds: [], breedingResults: [] }, ids = new Set(d.birds.map(b => b.id));
            rows.slice(1).forEach((cells, i) => {
                if (cells.every(c => c.trim() === '')) return;
                const row = {};
                columns.forEach((c, k) => { if (c && !row[c]) row[c] = (cells[k] || '').trim().replace(/^'(?='*[=+\-@\t\r])/, ''); });
                if (row.id && ids.has(row.id)) { existing++; return; }
                const sex = own(sexes, lower(row.sex));
                const colour = own(COLOR_MASTER, row.colour) ? row.colour : own(LABEL_TO_KEY, row.colour) || own(colourKeys, row.colour);
                const record = row.name && sex && colour ? this.recordFromForm({}, loci, sex, colour) : { error: true };
                if (record.error) { skipped.push(i + 2); return; }
                if (['black', 'red', 'plum'].includes(row.eyeColor)) record.observed.eyeColor = row.eyeColor;
                if (['none', 'sf', 'df', 'unknown'].includes(row.darkness)) record.observed.darkness = row.darkness;
                const birthDate = this.parseDate(row.birthDate);
                if (row.birthDate && !birthDate) badDates.push(i + 2);
                const bird = this._newRecord({ name: row.name, code: row.code, sex, lineage: row.lineage, notes: row.notes,
                    birthDate,
                    genotype: record.genotype, observed: record.observed }, row.id || this.generateId());
                d.birds.push(bird); ids.add(bird.id); count++;
            });
            return d;
        });
        if (count && !this.save(data)) return { success: false, error: T.storage_full };
        return { success: true, count, skipped, existing, badDates };
    },

    /** 表の生年月日を YYYY-MM-DD にする。年が先のもの・点で区切った日.月.年・どちらが日か決まるものだけを読み、決まらない（3/4/2024）・無い日付は空 */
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
        return real.getUTCMonth() === mo - 1 && real.getUTCDate() === d ? real.toISOString().slice(0, 10) : '';
    },

    clear() {
        localStorage.removeItem(this.STORAGE_KEY);
        this.init();
    },

    resetDemoData() {
        if (this._currentMode === 'demo') {
            localStorage.removeItem(this.STORAGE_KEY_DEMO);
            this.initDemoData();
            if (typeof refreshBirdList === 'function') refreshBirdList();
            if (typeof refreshDBSelectors === 'function') refreshDBSelectors();
            if (typeof refreshHealthSelectors === 'function') refreshHealthSelectors();
        }
    },

    getStats() {
        const birds = this.getAllBirds();
        const results = this.getBreedingResults();
        const males = birds.filter(b => b.sex === 'male').length;
        const females = birds.filter(b => b.sex === 'female').length;
        const lineages = [...new Set(birds.map(b => b.lineage).filter(l => l))];
        const phenotypes = {};
        birds.forEach(b => { const p = b.phenotype || 'Unknown'; phenotypes[p] = (phenotypes[p] || 0) + 1; });
        const colors = {};
        birds.forEach(b => { const c = b.observed?.baseColor || 'unknown'; colors[c] = (colors[c] || 0) + 1; });
        return { totalBirds: birds.length, males, females, lineages, phenotypes, colors, breedingResults: results.length, mode: this._currentMode };
    }
};

BirdDB.init();
