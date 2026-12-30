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

/** 選ぶ欄で、繁殖に使えない個体に付ける印（休ませている・譲った・死んだ） */
const statusTag = b => (BirdDB.isAway(b) ? ` [${uiText('status_' + b.status)}]` : '');

/** 使わなかった値・欄の名前を、知らせに出す短い文字にする */
const brief = v => [...String(typeof v === 'object' ? '…' : v)].slice(0, GenoData.data().briefChars).join('');

/** 「分からない」と読む言葉（名前の欄に書いてあっても、名前ではない） */
const UNKNOWN_WORDS = new Set(['不明', '不詳', '未詳', '未確認', 'わからない', '分からない', '無し', 'なし', 'unknown', 'not known', 'n/a', 'na', 'none', 'unbekannt', 'inconnu', 'inconnue', 'sconosciuto', 'sconosciuta', 'desconocido', 'desconocida',
        'tidak diketahui', 'ไม่ทราบ', 'ไม่รู้', 'desconhecido', 'desconhecida', 'onbekend', 'hindi alam', 'di alam', '不明♂', '不明♀']);

const BirdDB = {
    /** モード → その登録を保存する名前。モードの一覧も、ここだけ */
    MODES: { user: SAVED.USER, demo: SAVED.DEMO },
    isMode(mode) { return Object.keys(this.MODES).includes(mode); },
    isDemo() { return this._currentMode === 'demo'; },
    MODE_KEY: SAVED.MODE,
    /** デモの個体を作った、アプリの部品の印。部品（デモの記録・羽色の読み）が替わったら、保存済みのデモを作り直す */
    get DEMO_BUILD() { return typeof APP_BUILD === 'undefined' ? '' : APP_BUILD; },

    OLDEST_BIRTH: '1950-01-01',   // これより前の生年月日は、年の打ち間違いとして断る

    _currentMode: 'user',

    get STORAGE_KEY() {
        return this.MODES[this._currentMode];
    },

    // ========================================
    // モード管理
    // ========================================

    /** いまの登録の版（モードと、登録が変わった回数）。計画・健康評価・血統書が、出したときの登録のままかを見る */
    stamp() { return `${this.getMode()}:${this._revisions[this.getMode()]}`; },
    _revisions: { user: 0, demo: 0 },   // 登録ごとの、変わった回数（見ていないほうの登録も、変わったら進める）

    getMode() {
        return this._currentMode;
    },

    async setMode(mode) {
        if (!this.isMode(mode)) {
            console.error('Invalid mode:', mode);
            return;
        }

        if (mode === this._currentMode) return;   // いまのモードをもう一度押した: 結果や作業を消さない
        // モードの正本は、ここ（_currentMode）だけ。モードごとの作業を持つ画面は、leave で控え、enter で開く
        this._emit('leave');
        this._currentMode = mode;
        this._rememberMode(mode);
        this.updateModeUI();
        this._emit('enter');
        this._announce();   // 替えた先の保存データが読めなかったときの知らせ（broken）も、ここから出る
        if (!this._needsServer()) return;
        // デモの作成を待つ。待つ間に別のモードへ替わったら、そちらに任せる
        await (this.ready = this._prepare());
        if (this._currentMode === mode) this._emit('read', true);
    },

    updateModeUI() {
        const reset = document.getElementById('demoReset');
        if (reset) reset.hidden = !this.isDemo();
        Object.keys(this.MODES).forEach(m => { const b = document.querySelector(`.mode-btn[data-mode="${m}"]`), on = m === this._currentMode; b?.setAttribute('aria-pressed', String(on)); b?.classList.toggle('active', on); });
    },

    /** 選んだモードを残す。このタブの選択（sessionStorage）を優先して読む: 別のタブで切り替えても、再読み込みでこのタブのモードが替わらない */
    _rememberMode(mode) {
        try { Disk.write('session', this.MODE_KEY, mode); Disk.write('local', this.MODE_KEY, mode); } catch (e) { console.warn('[BirdDB] mode not kept:', e.message); }
    },
    _savedMode() {
        try { return Disk.read('session', this.MODE_KEY) || Disk.read('local', this.MODE_KEY); } catch (e) { return null; }
    },

    /** このブラウザに書き込めるか（保存の禁止・容量の不足）。書けないと、登録しても残らない */
    canStore() {
        try { Disk.write('local', SAVED.PROBE, '1'); Disk.drop('local', SAVED.PROBE); return true; } catch (e) { return false; }
    },

    init() {
        const savedMode = this._savedMode();
        if (this.isMode(savedMode)) {
            this._currentMode = savedMode;
        }
        // この窓のモードを、この窓の控えに残す。残さないと、別の窓で切り替えたあとの読み込み直しで、この窓まで替わる
        try { Disk.write('session', this.MODE_KEY, this._currentMode); } catch (e) { /* 控えられなくても使える */ }
        if (!this.load()) {
            this.save(this._empty());
        }

        this.ready = this._needsServer() ? this._prepare().then(() => { this._emit('read', true); }) : Promise.resolve();
        this.updateModeUI();

        console.log('[BirdDB] Initialized, mode:', this._currentMode, ', birds:', this.getAllBirds().length);

        return this;
    },

    /** デモの個体を、サーバーに聞いて作る必要があるか */
    _needsServer() {
        const data = this.load();
        return this.isDemo() && (!data?.birds?.length || data.settings?.demo?.build !== this.DEMO_BUILD);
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
            retryLater('prepare', () => this.prepared(true));   // つながるまで、自分で繰り返す
        }
    },

    /** 保存データの用意ができているか。まだなら、もう一度行う */
    async prepared(quiet = false) {
        if (!this._needsServer()) return true;
        await (this.ready = this._prepare(quiet));
        if (this._needsServer()) return false;
        this._emit('read', true);
        return true;
    },

    /** デモの個体。遺伝子型のある個体の羽色は、サーバーが遺伝子型から導く */
    async demoBirds() {
        const demo = this.generateDemoBirds();   // 記録の形は、取り込みと同じにそろえる（控えを読み戻しても、記録が変わらない）
        (await this._askRecords(demo.map(bird => ({ do: bird.observed ? 'import' : 'colour', bird })))).forEach((answer, i) => this._take(demo[i], answer));
        return demo;
    },

    /** 何も無い登録 */
    _empty() { return { birds: [], kin: [], settings: {} }; },

    /** デモの登録を書く。settings.demo: 作った部品の印と、家系（作ったときの系統の欄）ごとの、作った個体の番号（ここに無い個体は、利用者が足したもの） */
    _storeDemo(demo, { birds, kin, settings, joined } = this._empty()) {
        const families = {};
        demo.forEach(b => (families[b.lineage] ||= []).push(b.id));
        return this._store(this.MODES.demo, { birds: [...demo.map(b => this._shape(b)), ...birds], kin, joined, settings: { ...settings, demo: { build: this.DEMO_BUILD, families } } });
    },

    /** デモの登録を作り直す。利用者がデモに足した個体は、部品が替わっても残す */
    async initDemoData() {
        const key = this.MODES.demo;
        const demo = await this.demoBirds();
        // 待つ間に足した・直した・消した個体を元に戻さないように、答えが届いてから読む
        const read = () => { try { return this._parse(this._read(key))?.data; } catch (e) { return null; } };
        const now = read();
        if (now?.birds.length && now.settings?.demo?.build === this.DEMO_BUILD) return;   // 待つ間に、ほかの問い合わせか別の窓が作り終えた: 直したデモを元に戻さない
        const made = new Set([...Object.values(now?.settings?.demo?.families || {}).flat(), ...demo.map(b => b.id)]), mine = (now?.birds || []).filter(b => !made.has(b.id));   // その祖先（kin）も残す。使われないものは、保存のときに外れる
        this._storeDemo(demo, { birds: mine, kin: now?.kin || [], settings: now?.settings || {}, joined: now?.joined });
    },

    /**
     * v7.0: 24羽の家系図デモデータを生成
     * 曾祖父母8羽 → 祖父母4羽 → 父母2羽 → 子10羽
     * 曾孫の表現型が多様になるよう戦略的に設計
     */
    generateDemoBirds() {
        const birds = [];
        // ============================================================
        // v7.0 ヘルパー: 個体生成関数
        // ============================================================
        // 記録の羽色（observed）は、initDemoData が遺伝子型から導いて入れる
        const createBird = (id, name, sex, genotype, pedigree = null, generation = 0, lineage = this.DEMO_FAMILIES.A.lineage) => {
            return {
                id: id,
                name: name,
                code: id.toUpperCase().replace('_', ''),
                sex: sex,
                birthDate: `202${generation}-01-01`,
                lineage: lineage,
                genotype: { ...genotype, [GenoData.data().recordUnknownLoci]: [] },   // デモの遺伝子型は、全部の座位が分かっている
                pedigree: pedigree || this.createEmptyPedigree(),
                notes: `Demo G${generation}`,
            };
        };

        // Family C用ヘルパー: 遺伝型なし（推論用）で個体生成
        const createInferenceBird = (id, name, sex, colorKey, pedigree = null, generation = 0) => {
            // 遺伝子型は家系推定で推論する。全座位を「不明」として記録する（以前は空の記録で、交配計算が「入力どおりの記録」
            // として全座位を野生型で計算していた: ルチノーがグリーンになる）
            const unknownAll = { [GenoData.data().recordUnknownLoci]: Object.keys(GenoData.data().loci) };

            return {
                id: id,
                name: name,
                code: id.toUpperCase().replace('_', ''),
                sex: sex,
                birthDate: `202${generation}-01-01`,
                sire: null,
                dam: null,
                lineage: this.DEMO_FAMILIES.C.lineage,
                observed: {
                    baseColor: colorKey
                },
                genotype: unknownAll,  // 全座位が不明 - Family Inference で推論する
                pedigree: pedigree || this.createEmptyPedigree(),
                notes: `Demo G${generation} - For Inference`,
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
        }, null, 0, this.DEMO_FAMILIES.B.lineage);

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
        }, null, 0, this.DEMO_FAMILIES.B.lineage);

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
        }, null, 0, this.DEMO_FAMILIES.B.lineage);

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
        }, null, 0, this.DEMO_FAMILIES.B.lineage);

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
        }, null, 0, this.DEMO_FAMILIES.B.lineage);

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
        }, null, 0, this.DEMO_FAMILIES.B.lineage);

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
        }, null, 0, this.DEMO_FAMILIES.B.lineage);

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
        }, null, 0, this.DEMO_FAMILIES.B.lineage);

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
        }, 1, this.DEMO_FAMILIES.B.lineage);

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
        }, 1, this.DEMO_FAMILIES.B.lineage);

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
        }, 1, this.DEMO_FAMILIES.B.lineage);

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
        }, 1, this.DEMO_FAMILIES.B.lineage);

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
        }, 2, this.DEMO_FAMILIES.B.lineage);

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
        }, 2, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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
        }, fullPedigreeB, 3, this.DEMO_FAMILIES.B.lineage);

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

    /** デモの家系: 記号 → 作ったときの系統の欄と、名前（辞書の鍵）。先頭が、最初に開くもの。系統の欄は利用者が直せるので、個体は、作ったときの番号の一覧（settings.demo.families）で見分ける */
    DEMO_FAMILIES: { C: { lineage: 'Demo C', name: 'demo_family_empty_c' }, A: { lineage: 'Demo A', name: 'demo_family_known_a' }, B: { lineage: 'Demo B', name: 'demo_family_known_b' } },

    /** デモの家系の家系図。起点は、その家系で、親が居て子が居ない個体。兄弟は、ほかの家系図と同じ規則（autoPopulatePedigree）で並ぶ */
    getDemoPedigreeForFamilyMap(family) {
        const ids = this.load()?.settings?.demo?.families?.[this.DEMO_FAMILIES[family]?.lineage] || [], start = this.getAllBirds().find(b => ids.includes(b.id) && b.pedigree.sire && !this.getOffspring(b.id).length);
        return start ? this.autoPopulatePedigree(start.id) : null;
    },

    /** 家系図に置く個体の、記録の欄（書いていない欄も、空で持つ）。羽色は、登録の記録と同じく observed（表）と phenotype（独自の名前） */
    placed: ({ name = '', code = '', sex = 'unknown', observed, phenotype = '', genotype, inbreedingGen = 0, pedigree }) => ({ name, code, sex, observed: observed || {}, phenotype, genotype: genotype || {}, inbreedingGen, pedigree: pedigree || {} }),

    /** 登録の記録 → 家系図に置く個体。登録の個体と、登録から消した個体は番号（dbId）で置く。手で書いた祖先は、名前で見分ける（番号は、書いた文字なので） */
    mapBird(record) {
        return { id: record.id, ...(record.written ? {} : { dbId: record.id, dbUpdated: record.updatedAt || '' }), ...this.placed(record) };
    },

    /**
     * v7.3.22: 個体のpedigreeを辿って家系図データを自動構築
     * @param {string} birdId - 起点となる個体ID（子または親）
     * @returns {Object} FamilyMap用データ構造
     */
    autoPopulatePedigree(birdId) {
        const birds = this.getAllBirds();
        const toBirdData = id => { const bird = this.recordOf(id); return bird ? this.mapBird(bird) : null; };   // 登録していない祖先も置く

        const startBird = this.getBird(birdId);
        if (!startBird) {
            console.warn(`[BirdDB] Bird not found: ${birdId}`);
            return null;
        }

        // 祖先の位置ごとの番号: 本人の血統欄（_lineOf が、父母をたどったもの）
        const at = startBird.pedigree || {};

        // 兄弟姉妹（同じ親を持つ個体）を自動検索
        const offspringIds = at.sire && at.dam ? birds.filter(b => b.pedigree.sire === at.sire && b.pedigree.dam === at.dam).map(b => b.id) : [birdId];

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
        return ANCESTOR_NAMES[position]?.map(key => uiText(key)).join(' ') || position;
    },

    createEmptyPedigree() {
        return Object.fromEntries(GenoData.ancestors().map(pos => [pos, null]));
    },

    // ── 祖先の持ち方 ── どの鳥も、1羽に1つの記録。登録した個体は birds、登録していない祖先は kin にあり、どちらも親は sire・dam の番号だけを持つ。
    // kin は3種類: 手で書いた祖先（written。番号は書いた文字）・登録から消した個体や、番号だけ分かる個体・名前の分からない中間の祖先（blank）。
    // 祖父母より上は、読むたびに父母をたどって求める（_lineOf）。祖先を書く入口は _write だけ、2つの記録を1羽にまとめる入口は _join だけ

    /** 登録していない祖先の記録として読めるか */
    _isKin(k) { return !!k && typeof k === 'object' && typeof k.id === 'string' && !!k.id; },

    /** 記録の引き出し: 番号 → 1羽の記録。登録の番号と kin の番号が同じなら、登録のほう */
    _index(data) {
        const kin = data.kin = data.kin || [], birds = new Set(data.birds.map(b => b.id)), byId = new Map([...kin, ...data.birds].map(b => [b.id, b]));
        const key = (sex, text) => GenoData.sexMark(sex) + nameKey(text);
        let names = null;   // 手で書いた祖先の、性別と名前（コード）→ 記録
        const learn = k => { if (k.written) this._callings(k).forEach(v => { if (!names.has(key(k.sex, v))) names.set(key(k.sex, v), k); }); };
        return {
            data, get: id => byId.get(id) || null, isBird: id => birds.has(id), all: () => byId.values(),
            written: (sex, text) => { if (!names) { names = new Map(); kin.forEach(learn); } return names.get(key(sex, text)) || null; },
            add: said => { const k = this._kinShape(said); kin.push(k); byId.set(k.id, k); if (names) learn(k); return k; },
            rename: (k, id) => { if (byId.get(k.id) === k) byId.delete(k.id); while (byId.has(id)) id += ' ' + GenoData.sexMark(k.sex); k.id = id; byId.set(id, k); names = null; },
            drop: k => { const i = kin.indexOf(k); if (i >= 0) kin.splice(i, 1); if (byId.get(k.id) === k) byId.delete(k.id); names = null; }
        };
    },

    /** 記録の呼び名: 名前・コード・「名前 (コード)」 */
    _callings({ name, code }) { return [name, code, name && code ? birdTag({ name, code }) : ''].filter(v => !this.isUnknownName(v)); },

    /** 書いた文字が、この個体の呼び名のどれかか */
    calls(text, bird) { return this._callings(bird).some(v => nameKey(v) === nameKey(text)); },

    /** 書かれた祖先（番号か文字）が、どの記録のことか。雄の欄と雌の欄の同じ名前は、別の鳥。無ければ null */
    _find(ix, text, side) {
        const sex = GenoData.sexAt(side || 'sire'), hit = ix.get(text);
        return hit && !(hit.written && hit.sex !== sex) ? hit : ix.written(sex, text);
    },

    /** 書かれた祖先の記録。どこにも無ければ、1羽の記録を kin に作る。書かれた形: 番号・文字・{ id, name, code } */
    _who(ix, said, side) {
        const { id = null, name = '', code = '' } = typeof said === 'object' ? said : { id: said }, sex = GenoData.sexAt(side || 'sire'), text = id || name || code;
        const hit = this._find(ix, text, side);
        if (hit) return hit;
        if (id && (name || code || [this.ID.bird, this.ID.kin].some(head => id.startsWith(head)))) return ix.add({ id, name, code, sex });   // 番号の分かる、登録に無い個体
        let free = text;
        while (ix.get(free)) free += ' ' + GenoData.sexMark(sex);   // 同じ名前の、性別の違う祖先が、もう居る
        return ix.add({ id: free, name: name || (code ? '' : text), code, sex, written: true });
    },

    /** ids の個体と、その祖先の番号の全部（親子のつながりをさかのぼるのは、ここだけ）。goal に着いたら止まる */
    _above(ix, ids, goal = null) {
        const seen = new Set();
        for (const queue = [...ids]; queue.length && !seen.has(goal);) {
            const id = queue.pop(), b = id && !seen.has(id) && ix.get(id);
            if (id) seen.add(id);
            if (b) queue.push(b.sire, b.dam);
        }
        return seen;
    },
    /** from の祖先（from 自身も）に goal が居るか */
    _leads(ix, from, goal) { return this._above(ix, [from], goal).has(goal); },

    /** 血統欄の形（父母から曾祖父母まで。位置 → 番号）で読む。名前の分からない祖先の位置は空ける */
    _lineOf(bird, ix) {
        const out = this.createEmptyPedigree(), at = {};
        Object.keys(out).forEach(k => {
            const cut = k.lastIndexOf('_'), child = cut < 0 ? bird : at[k.slice(0, cut)];
            at[k] = child ? ix.get(child[k.slice(cut + 1)]) : null;
            if (at[k] && !at[k].blank) out[k] = at[k].id;
        });
        return out;
    },

    /** 血統欄の形で書かれた祖先を、個体から取り出す。個体に残るのは、父と母の番号の欄だけ（空にして返すので、_write で入れる） */
    _takeLine(b) {
        const p = b.pedigree && typeof b.pedigree === 'object' ? b.pedigree : {}, line = Object.fromEntries(Object.keys(this.createEmptyPedigree()).map(k => [k, p[k] || null]));
        ['sire', 'dam'].forEach(side => {
            const ref = b[side] && typeof b[side] === 'object' ? b[side] : { id: b[side] }, id = line[side] || ref.id || null;
            line[side] = (ref.id || null) === id ? { id, name: ref.name || '', code: ref.code || '' } : id;
            b[side] = null;
        });
        delete b.pedigree;
        return line;
    },

    /**
     * 血統欄の形で書かれた祖先を、1羽ずつの記録に入れる（祖先を書く、ただ1つの入口）。says: [{ bird, line, shown, own, over, apart, force }]
     *   own: bird 自身の記録として書く（父と母は、書いたとおりになる）。shown: 書いた人に見えていた値。見えていた値を直した・消したときだけ、もうある記録を替える
     *   force: 画面を開いたあとに別の窓で直された記録も、画面で直した欄は、その値に替える（上書きしてよいと答えたとき）
     *   over: 見えていなくても、書いてある値に替えてよい個体の番号（ファイルの内容に置き換えると答えたとき）。それ以外の個体の祖先でもある記録は替えない
     * 見えていた、手で書いた祖先の文字を、どこにも無い文字に直した: 同じ1羽の名前の直しなので、その記録の名前を替える（その先の祖先も、ほかの子孫とのつながりも残る）。別の鳥だと答えたとき（apart）は、別の記録を作る
     * 登録済みの個体の親は、その個体の記録が正本なので、ほかの個体の欄からは替えない（手で書いた祖先だけは直せる）。空いていれば入れる。
     * 1度に書く記録どうしが食い違う親は、どちらが正しいか分からないので入れない
     * @return {{ loops: Array, unused: Array, renamed: Array }} 輪になるので外した親 { bird, field, id }・使わなかった祖先 { bird, field, id, kept }・名前を直した祖先 { field, was, name, id, places: 同じ祖先が出ていて直していない位置 }
     */
    _write(ix, says) {
        const loops = [], unused = [], renamed = [], moved = new Map(), sawAt = says.map(() => ({})), fields = Object.keys(this.createEmptyPedigree()), at = says.map(() => ({}));
        const idOf = v => { const text = v && typeof v === 'object' ? v.id || v.name || v.code : v; return text && (ix.get(text) || !this.isUnknownName(text)) ? text : null; };   // 「不明」は空欄と同じ（その番号の個体が居れば、番号）
        for (const depth of new Set(fields.map(k => k.split('_').length))) {   // 祖先の位置は、近い世代から並んでいる（PEDIGREE_PARENTS）
            const claims = new Map(), gaps = [], met = [];
            says.forEach(({ bird, line, shown, own, over, apart, force }, i) => fields.filter(k => k.split('_').length === depth).forEach(k => {
                const cut = k.lastIndexOf('_'), side = k.slice(cut + 1), child = cut < 0 ? bird : at[i][k.slice(0, cut)];
                if (!child) return;
                const now = ix.get(child[side]), real = now && !now.blank ? now : null, read = idOf(line[k]), text = moved.get(read) || read, said = !text ? null : text === read ? line[k] : text,   // moved: いま名前を直した祖先の、前の番号 → いまの番号
                    saw = !!shown && (cut < 0 || (sawAt[i][k.slice(0, cut)] && (child.blank ? !shown[k.slice(0, cut)] : (moved.get(shown[k.slice(0, cut)]) || shown[k.slice(0, cut)]) === child.id))),   // 画面に出ていた値は、たどった道筋の子がどれも、出ていたときと同じときだけ比べる（父を選び直したら、前の父の祖先とは比べない）
                    was = (sawAt[i][k] = saw) ? moved.get(shown[k]) || shown[k] || null : undefined, mine = !!own && child === bird;
                if (saw && !mine && text === was && (text || real)) { at[i][k] = !text || real?.id === was ? now : null; return; }   // 出ていただけで、直していない: 書いたことにしない（別の窓や、もう一方の位置で直した記録を、元に戻さない）
                const seen = !!real && saw && (was === real.id || !!force) && (mine || !ix.isBird(child.id) || !!real.written);   // 見えていて、ここで直せる値
                const other = said && ix.get(text), same = said && real && (text === real.id || ((!other || other.written) && this.calls(text, real)));
                if (other?.blank && real) { met.push([other, real]); at[i][k] = real; return; }   // 書いた記録では名前が分からないが、こちらでは分かっている
                if (!said || same) {
                    if (!said && real && (mine || seen)) { child[side] = null; at[i][k] = null; }
                    else at[i][k] = now;
                    if (!at[i][k] && fields.some(x => x.startsWith(k + '_') && idOf(line[x]))) gaps.push({ i, k, child, side });   // 名前は分からないが、その先の祖先が書いてある
                    return;
                }
                const typed = typeof said === 'string' ? said : said.id ? '' : said.name;
                if (seen && real.written && !apart && typed && !this._find(ix, typed, side) && was === real.id && fields.every(x => shown[x] !== real.id || idOf(line[x]) === real.id || nameKey(idOf(line[x])) === nameKey(typed))) {
                    const from = real.id;
                    renamed.push({ field: k, was: birdTag(real), name: typed, id: from, places: fields.filter(x => shown[x] === from && idOf(line[x]) === from) });
                    ix.rename(real, typed); Object.assign(real, { name: typed, code: '' });
                    for (const b of ix.all()) ['sire', 'dam'].forEach(x => { if (b[x] === from) b[x] = real.id; });
                    moved.set(from, real.id);
                    at[i][k] = real;
                    return;
                }
                if (real && !mine && !seen && !(over && (!ix.isBird(child.id) || real.written) && this._below(ix, child.id).every(id => over.has(id)))) { if (was !== text) unused.push({ bird, field: k, id: text, kept: real.id }); return; }
                const key = JSON.stringify([child.id, side]);
                claims.set(key, [...(claims.get(key) || []), { i, k, bird, child, side, mine, next: this._who(ix, said, side) }]);
            }));
            claims.forEach(list => {
                const heard = list.some(c => c.mine) ? list.filter(c => c.mine) : list, [{ child, side, mine, next }] = heard;
                if (heard.some(c => c.next !== next)) { heard.forEach(c => unused.push({ bird: c.bird, field: c.k, id: c.next.id, kept: null })); return; }
                if (!mine && this._leads(ix, next.id, child.id)) { heard.forEach(c => loops.push({ bird: c.bird, field: c.k, id: next.id })); return; }
                const now = ix.get(child[side]);
                child[side] = next.id;
                if (now?.blank && now !== next && !this._join(ix, now, next)) ix.drop(now);   // 分からなかった祖先が誰か分かった: その先の祖先を引き継ぐ
                list.forEach(c => { at[c.i][c.k] = c.next === next ? next : null; });
            });
            met.forEach(([blank, real]) => this._join(ix, blank, real));
            gaps.forEach(({ i, k, child, side }) => { at[i][k] = ix.get(child[side]) || ix.add({ id: this.ID.kin + Date.now().toString(36) + Math.random().toString(36).slice(2, 10), name: '', code: '', sex: GenoData.sexAt(side), blank: true }); child[side] = at[i][k].id; });
            // 自分の先祖が自分になる親の欄は外す。先に全部を入れてから、書いた順に見る
            if (depth === 1) says.forEach(({ bird, own }, i) => { if (own) ['sire', 'dam'].forEach(side => { if (bird[side] && this._leads(ix, bird[side], bird.id)) { loops.push({ bird, field: side, id: bird[side] }); bird[side] = null; at[i][side] = null; } }); });
        }
        return { loops, unused, renamed };
    },

    /** この鳥（自身も）と、その子孫のうち、登録済みの個体の番号 */
    _below(ix, id) {
        const seen = new Set([id]), all = [...ix.all()];
        for (let grew = true; grew;) { grew = false; all.forEach(b => { if (!seen.has(b.id) && (seen.has(b.sire) || seen.has(b.dam))) { seen.add(b.id); grew = true; } }); }
        return [...seen].filter(x => ix.isBird(x));
    },

    /** 記録に値のある座位 [[座位, 値], …]（分からない座位は、記録に値が無い） */
    knownLoci(b) { return GenoData.loci().filter(l => b?.genotype?.[l]).map(l => [l, b.genotype[l]]); },
    /** この記録は、羽色か、確かめた遺伝子型を言っているか（サーバーの GeneticsCalculator::says と同じ問い） */
    says(b) { return !!b?.observed?.baseColor || this.knownLoci(b).length > 0; },
    saysSame(a, b) { return JSON.stringify(this.knownLoci(a)) === JSON.stringify(this.knownLoci(b)); },

    /** into で空いている親・遺伝子型・近親の世代数を、同じ鳥の記録 from から入れる。into に書いてある親のほうが正しい。入れたものの名前を返す。使わなかったものは lost に足す。counted: into の世代数は、0 でも書いてある値 */
    _fill(ix, into, from, lost = [], counted = false) {
        const kept = [];
        ['sire', 'dam'].forEach(side => {
            const theirs = ix.get(from[side]), ours = ix.get(into[side]);
            if (!theirs || theirs === ours) return;
            if (ours && !ours.blank) { if (theirs.blank) this._join(ix, theirs, ours); else if (!this._callings(theirs).some(v => this.calls(v, ours))) lost.push(`${this.positionName(side)}: ${birdTag(theirs)} → ${birdTag(ours)}`); return; }
            if (this._leads(ix, theirs.id, into.id)) return;
            into[side] = theirs.id;
            if (ours) this._join(ix, ours, theirs);
            if (!theirs.blank) kept.push(`${this.positionName(side)}: ${birdTag(theirs)}`);
        });
        // 遺伝子型と羽色: into が何も言っていない（どの座位も不明）なら from の記録に戻す。into が別の値を言っていれば、そちらが正しい
        const look = b => b.observed?.baseColor || '';
        if (this.knownLoci(from).length && !this.saysSame(from, into)) {
            if (!this.knownLoci(into).length && from.sex === into.sex && (!look(into) || look(into) === look(from))) { ['genotype', 'observed', 'phenotype'].forEach(k => { if (from[k]) into[k] = from[k]; }); kept.push(uiText('cert_genotype')); }
            else lost.push(uiText('cert_genotype'));
        }
        if (from.inbreedingGen && from.inbreedingGen !== into.inbreedingGen) {
            const text = `${uiText('inbreeding_gen')}: ${from.inbreedingGen}`;
            if (into.inbreedingGen || counted) lost.push(text); else { into.inbreedingGen = from.inbreedingGen; kept.push(text); }
        }
        return kept;
    },

    /** 2つの記録が同じ鳥だった: from（kin）の子を into の子にし、into で空いている欄を from で埋めて、from を消す（番号の引き継ぎは、登録の joined に残す。idNow がたどる）。どちらかが、もう一方の祖先なら、同じ鳥ではないので何もしない。入れたものの名前か、null */
    _join(ix, from, into, lost = []) {
        if (from === into || ix.get(from.id) !== from || this._leads(ix, from.id, into.id) || this._leads(ix, into.id, from.id)) return null;
        for (const b of ix.all()) ['sire', 'dam'].forEach(side => { if (b[side] === from.id) b[side] = into.id; });
        ix.drop(from);
        if (!from.blank) (ix.data.joined ||= {})[from.id] = into.id;
        return this._fill(ix, into, from, lost);
    },

    /**
     * 保存する形にそろえる: 血統欄の形で書かれた個体（見本・取り込んだファイル）を1羽ずつの記録にし、もう誰の祖先でもない kin を外す。
     * 羽色から作れる名前も持たない。返すのは _write の答え。消した個体の記録とまとめたら、tell(個体, 入れたもの, 使わなかったもの) を呼ぶ（counted は、世代数の書いてある個体の番号）
     */
    _tidy(data, tell = () => {}, counted = new Set()) {
        data.kin = (Array.isArray(data.kin) ? data.kin : []).filter(k => this._isKin(k));
        const ix = this._index(data), sides = ['sire', 'dam'];
        data.birds.forEach(b => { this._ownName(b); sides.forEach(side => { b[side] = b[side] || null; }); });
        const loose = data.birds.filter(b => b.pedigree || sides.some(side => b[side] && (typeof b[side] !== 'string' || !ix.get(b[side]))));
        const said = this._write(ix, loose.map(bird => ({ bird, line: this._takeLine(bird), own: true })));
        // 登録の番号が、手で書いた、性別の違う祖先の文字と同じ: 別の鳥なので、祖先のほうの番号を替える
        data.kin.filter(k => k.written && ix.isBird(k.id) && GenoData.isSexed(ix.get(k.id).sex) && ix.get(k.id).sex !== k.sex).forEach(k => { const was = k.id, side = GenoData.sideOf(k.sex); ix.rename(k, was + ' ' + GenoData.sexMark(k.sex));
            for (const b of ix.all()) if (b[side] === was) b[side] = k.id; });
        data.kin.filter(k => ix.isBird(k.id)).forEach(k => { data.kin.splice(data.kin.indexOf(k), 1); const lost = [], bird = ix.get(k.id); tell(bird, this._fill(ix, bird, k, lost, counted.has(k.id)), lost); });   // 登録された: 記録は1つにする
        const used = this._above(ix, data.birds.flatMap(b => [b.sire, b.dam]));
        data.kin = data.kin.filter(k => used.has(k.id));
        return said;
    },

    /** 画面と計算が読む形: 1羽の記録に、父母の番号からたどった血統欄と、父・母の名前とコードを付ける */
    _resolved(bird, ix) {
        const named = side => { const ref = ix.get(bird[side]); return ref && !ref.blank ? { id: ref.id, name: ref.name || '', code: ref.code || '' } : null; };
        return { ...bird, sex: this._sexOf(bird, ix), sire: named('sire'), dam: named('dam'), pedigree: this._lineOf(bird, ix) };
    },

    /**
     * その個体の性別。記録が「不明」でも、だれかの父ならオス、だれかの母ならメス（両方の欄に居る個体は、不明のまま）。
     * 一覧・登録画面・血統書・計算は、どれもこの性別で読む
     */
    _sexOf(bird, ix) {
        if (GenoData.isSexed(bird.sex)) return bird.sex;
        if (!ix.parents) ix.parents = Object.fromEntries(['sire', 'dam'].map(side => [side, new Set([...ix.all()].map(b => b[side]))]));
        const as = Object.keys(ix.parents).filter(side => ix.parents[side].has(bird.id));
        return as.length === 1 ? GenoData.sexAt(as[0]) : bird.sex;
    },

    /** いまの登録を読む形にしたもの { birds, byId, kin, ix }。withSnapshot の中では、同じ答えを使い回す */
    _now() {
        const data = this.load() || this._empty();
        if (this._snapshot?.now) return this._snapshot.now;
        const ix = this._index(data), birds = data.birds.map(b => this._resolved(b, ix)), now = { data, ix, birds, byId: new Map(birds.map(b => [b.id, b])),
            kin: data.kin.filter(k => !k.blank).map(k => ({ ...this._shape({}), ...this._resolved(k, ix), away: true })) };
        if (this._snapshot) this._snapshot.now = now;
        return now;
    },

    /** 祖先の欄に書かれた番号か文字 → その記録の番号（登録・手で書いた祖先・消した個体）。無ければ null。何度も引くので、引き出しを1つ作って返す */
    finder() { const { ix } = this._now(); return (text, side) => { const b = this._find(ix, String(text), side); return b && !b.blank ? b.id : null; }; },

    /**
     * 登録画面の血統（entered。shown は画面に出していた値）を保存したら、どうなるか（保存はしない）
     * @return {{ pedigree: Object, fixed: string[], loop: ?Object, unused: Array, renamed: Array, recorded: Object }} fixed: 登録済みの個体の記録にあるので、この画面では直せない位置。recorded: 選んである父母から、いまの登録でたどった血統
     */
    tryPedigree(id, entered, shown = {}, force = false) {
        const attempt = (line, shown) => {
            const now = this.load() || { birds: [] }, data = { birds: now.birds.map(b => ({ ...b })), kin: (now.kin || []).map(k => ({ ...k })) };
            let bird = data.birds.find(b => b.id === id);
            if (!bird) data.birds.push(bird = { id: this.PLACE + 'new', sire: null, dam: null });
            const ix = this._index(data);
            return { ix, bird, said: this._write(ix, [{ bird, line, shown, own: true, force }]) };
        };
        const { ix, bird, said } = attempt(entered, shown), pedigree = this._lineOf(bird, ix), only = attempt({ sire: entered.sire, dam: entered.dam }, {});
        const fixed = Object.keys(pedigree).filter(k => { const cut = k.lastIndexOf('_'), child = cut > 0 && pedigree[k.slice(0, cut)]; return child && ix.isBird(child) && pedigree[k] && !ix.get(pedigree[k]).written; });
        said.loops.forEach(({ field, id: up }) => { pedigree[field] = up; });   // 輪になる欄は、断る文を出すために残す
        return { pedigree, fixed, loop: said.loops[0] || null, unused: said.unused.map(x => ({ ...x, name: birdTag(ix.get(x.id) || { name: x.id }) })), renamed: said.renamed, recorded: this._lineOf(only.bird, only.ix) };
    },

    /** 父（母）が別の個体に替わったら、前の父（母）につながる祖先を外す。不明だった父（母）が分かっただけなら、手で入力した祖先は残す */
    dropReplacedParent(pedigree, previous) {
        const out = { ...pedigree };
        ['sire', 'dam'].forEach(side => this.dropAbove(out, side, (previous || {})[side], out[side]));
        return out;
    },

    /** 血統欄の place に居た was が、別の個体 now に替わった: その先に書いてある祖先は別の個体のものなので外す（規則はここだけ。家系図も使う）。was が無ければ、同じ個体の名前が分かっただけなので残す */
    dropAbove(pedigree, place, was, now) {
        if (was && was !== (now || null)) Object.keys(pedigree).filter(k => k.startsWith(place + '_')).forEach(k => { pedigree[k] = null; });
    },

    // ========================================
    // 記録の読み（genetics.php の BirdRecord の答え）
    // ========================================

    /** 1羽の記録の欄と、書かれていないときの値（記録の欄の一覧は、ここだけ）。登録・取り込み・デモ・読み込みのどの道も、_shape でこの形にする */
    RECORD: { id: '', name: '', code: '', sex: 'unknown', birthDate: '', sire: null, dam: null, lineage: '', observed: {}, genotype: {}, inbreedingGen: 0, notes: '' },
    /** 書かれていなければ、欄ごと持たない欄 → 持つか。status: 繁殖に使えない個体だけ。fromParents: 親の記録から導いた座位（親を直したときに、見直す個体を言うため）。phenotype: 作れない羽色の名前だけ */
    RARE: { pedigree: b => !!b.pedigree, phenotype: b => !!b.phenotype, status: b => BirdDB.isAway(b), fromParents: b => b.fromParents?.length > 0, updatedAt: b => !!b.updatedAt },
    /** 登録していない祖先（kin）の欄。いつもある欄と、書かれているときだけ持つ欄（written: 手で書いた名前だけの祖先、blank: 名前の分からない祖先）。作る所はどこも _kinShape を通る */
    KIN: ['id', 'name', 'code', 'sex', 'sire', 'dam'],
    KIN_RARE: ['observed', 'genotype', 'inbreedingGen', 'phenotype', 'written', 'blank'],
    _kinShape(k) { return Object.fromEntries([...this.KIN.map(f => [f, k[f] || this.RECORD[f]]), ...this.KIN_RARE.filter(f => k[f]).map(f => [f, k[f]])]); },

    _shape(bird) {
        const plain = Object.entries(this.RECORD).map(([k, none]) => [k, bird[k] || (none && typeof none === 'object' ? { ...none } : none)]);
        return Object.fromEntries([...plain, ...Object.entries(this.RARE).filter(([, has]) => has(bird)).map(([k]) => [k, bird[k]])]);
    },

    /** 近親の世代数として読む。0 から正本の上限までの整数でなければ null。書かれていなければ 0 */
    readGenerations(value) {
        const n = value === '' || value === null || value === undefined ? 0 : typeof value === 'object' ? NaN : Number(value);
        return Number.isInteger(n) && n >= 0 && n <= GenoData.data().maxInbreedingGen ? n : null;
    },

    /** サーバーに送るもの: 性別・遺伝子型・羽色だけ（名前・コード・メモは送らない） */
    _sent({ sex, genotype, observed, phenotype }) { return { sex, genotype, observed, phenotype }; },

    /** 記録をまとめて1回で聞く。つながらない・答えが読めないときは例外 */
    async _askRecords(items) {
        if (!items.length) return [];
        const answer = await askServer(JSON.stringify({ action: 'records', items: items.map(i => ({ do: i.do, bird: this._sent(i.bird) })) }));
        // 答えの形が崩れていれば、読めなかったものとして扱う（以前は、読みの無い答えを受けて、登録画面が同じ問い合わせを繰り返し続けた）
        const whole = (a, i) => a?.view && typeof a.view === 'object' && (items[i].do === 'view' || a.record?.genotype);
        if (answer.items?.length !== items.length || !answer.items.every(whole)) throw new Error('incomplete answer');
        return answer.items;
    },

    /** 取り込みの途中でサーバーに聞く。{ answer }。つながらない・待つ間にモードが替わった（別の登録へ入れない）ときは { failed }（取り込みの結果として返す形） */
    async _askInMode(ask) {
        const key = this.STORAGE_KEY;
        try {
            const answer = await ask();
            return key === this.STORAGE_KEY ? { answer } : { failed: { success: false, error: uiText('mode_switched') } };
        } catch (e) { return { failed: { success: false, error: askFailure(e) } }; }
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
     * 取り込んだファイルなどに書かれていた、作れない名前だけ（利用者の呼び名は、ほかに持ち主が居ない）。作れる名前と同じ文字なら外す
     */
    _ownName(bird, view = this.knownView(bird)) {
        const key = bird.observed?.baseColor, def = key ? GenoData.colour(key) : view?.name;
        if (!bird.phenotype || [def?.ja, def?.en, key && keyToLabel(key)].includes(bird.phenotype)) delete bird.phenotype;
        return bird;
    },

    /** 羽色の名前（いまの言語）。定義に無い組み合わせは、サーバーが作った名前 {ja, en} */
    _nameOf(observed, name) {
        return observed?.baseColor ? keyToLabel(observed.baseColor) : localName(name);
    },

    _views: new Map(),
    _asking: new Map(),
    /** まだ聞いていない記録（個体の読みの鍵 → 個体）と、答えが届いたら描き直すもの。聞けなかった分もここに戻す。soon: このあとすぐ聞く予約があるか */
    _queue: { birds: new Map(), draws: new Set(), soon: false },
    viewKey(bird) { return JSON.stringify([bird.sex, bird.genotype, this.lookOf(bird)]); },

    /** 羽色の記録のうち、サーバーが見た目を読むのに使う欄（羽色と、だれが言った羽色か） */
    lookOf(bird) { return { baseColor: bird.observed?.baseColor || '', source: bird.observed?.source || '' }; },

    /**
     * 個体の記録の読み（BirdRecord::view の答え）。まだ聞いていなければ null を返し、ほかの個体の分とまとめて聞く。
     * redraw を渡すと、答えが届いたあとに呼ぶ
     */
    view(bird, redraw = null) {
        const key = this.viewKey(bird), view = this._views.get(key);
        if (view) return view;
        const queue = this._queue;
        if (redraw) queue.draws.add(redraw);
        queue.birds.set(key, bird);
        if (!queue.soon) { queue.soon = true; setTimeout(() => this.readPending()); }
        return null;
    },

    /** もう聞いてある読み（無ければ undefined。聞きには行かない） */
    knownView(bird) { return this._views.get(this.viewKey(bird)); },

    /** たまっている分を聞く。quiet: 自分で繰り返すとき（つながらないことは、もう知らせてある） */
    async readPending(quiet = false) {
        const { birds, draws } = this._queue;
        retryLater('views');
        if (!birds.size) return;
        this._queue = { birds: new Map(), draws: new Set(), soon: false };
        try { await this.views([...birds.values()]); }
        catch (e) {
            if (!quiet) showToast(askFailure(e), 'error');
            // つながり直したら、自分で読み直して描き直す（以前は「?」や前の言語の名前が、画面を開き直すまで残った）
            birds.forEach((bird, key) => this._queue.birds.set(key, bird)); draws.forEach(draw => this._queue.draws.add(draw));
            retryLater('views', () => this.readPending(true));
            return;
        }
        draws.forEach(draw => draw());
    },

    /** 個体の記録の読みを、聞いていないものだけ聞いてから返す。つながらないときは例外 */
    async views(birds) {
        const keyed = new Map(birds.map(b => [this.viewKey(b), b])), missing = [...keyed].filter(([key]) => !this._views.has(key) && !this._asking.has(key));
        if (missing.length) {
            const asked = this._askRecords(missing.map(([, { sex, genotype, observed }]) => ({ do: 'view', bird: { sex, genotype, observed: this.lookOf({ observed }) } })))
                .then(answers => missing.forEach(([key], i) => this._views.set(key, answers[i].view))).finally(() => missing.forEach(([key]) => this._asking.delete(key)));
            missing.forEach(([key]) => this._asking.set(key, asked));
        }
        await Promise.all([...keyed.keys()].map(key => this._asking.get(key)));   // 聞いている途中の個体は、同じ答えを待つ
        return birds.map(b => this._views.get(this.viewKey(b)));
    },

    /** 遺伝子型の短い表示（健康チェックの親の一覧など）。まだ聞いていなければ NONE.unknown */
    shortGenotype(bird, redraw) {
        return this.view(bird, redraw)?.short || NONE.unknown;
    },

    /**
     * 登録の入力（[{sex, known, unknown, colour, …}]）から、保存する記録を作る。羽色との照合・相は genetics.php の BirdForm（infer.php の form）が決める。
     * つながらない・答えが読めないときは例外
     * @return {Promise<Array<{genotype, observed, phases}|{error, phases}>>}
     */
    async recordsFromForm(items) {
        const answer = items.length ? await askServer(JSON.stringify({ action: 'form', items })) : { items: [] };
        if (answer.items.length !== items.length) throw new Error('incomplete answer');
        return answer.items;
    },

    /**
     * まとめて読むあいだ、保存データの読み直し（JSON の解析）を1回にする。fn の中は読むだけにする（同じ記録を使い回すため）。
     * 繁殖計画は個体を何千回も引くので、毎回読み直すと画面が8秒固まっていた
     */
    withSnapshot(fn) {
        if (this._snapshot) return fn();
        this._snapshot = { data: this.load(), now: null };
        try { return fn(); } finally { this._snapshot = null; }
    },

    /** 保存した文字列 → { data: 登録, broken: 読み飛ばした記録の数 }（保存した登録を読むのは、ここだけ）。何も無ければ null、読めなければ例外 */
    _parse(raw) {
        const data = raw ? JSON.parse(raw) : null;
        if (!data) return null;
        if (!Array.isArray(data.birds)) throw new Error('no birds list');
        const birds = data.birds.filter(b => b && typeof b === 'object'), kin = Array.isArray(data.kin) ? data.kin.filter(k => this._isKin(k)) : [];   // 壊れた1件で、画面全体を止めない
        const broken = data.birds.length - birds.length + (Array.isArray(data.kin) ? data.kin.length - kin.length : data.kin ? 1 : 0);
        this._tidy(Object.assign(data, { birds: birds.map(b => this._shape(b)), kin }));
        return { data, broken };
    },

    load() {
        if (this._snapshot) return this._snapshot.data;
        const raw = this._read(this.STORAGE_KEY);
        try {
            const read = this._parse(raw);
            if (read?.broken) this.keepBroken(this.STORAGE_KEY, raw, read.broken);   // 読めない記録は、次の保存で消える: その前に元の文字列を残す
            return read?.data || null;
        } catch (e) {
            console.error('BirdDB load error:', e);
            if (raw) this.keepBroken(this.STORAGE_KEY, raw);
            return null;
        }
    },

    /** この保存データを最後に開いた、アプリの部品の印。別の窓が新しい部品で開いたあと、古い窓が書くと、古い部品の知らない欄が欠ける */
    BUILD_KEY: SAVED.BUILD,
    _claim() {
        try { if (typeof APP_BUILD !== 'undefined') Disk.write('local', this.BUILD_KEY, APP_BUILD); } catch (e) { /* 空きが無い: いま入っている印を見張る */ }
        try { this._claimed = Disk.read('local', this.BUILD_KEY); } catch (e) { /* 読めないことは _read が扱う */ }
    },
    _outdated() { try { const now = Disk.read('local', this.BUILD_KEY); return !!now && this._claimed !== undefined && now !== this._claimed; } catch (e) { return false; } },

    /**
     * 上書きを止めている保存データの名前 → 理由（画面の文の名前）
     *   storage_unread: 読むこと自体が失敗した。「何も無い」とは違うので、読めるようになるまで上書きしない（以前は、1回の失敗で空の登録に替わった）
     *   storage_locked: 読めない中身を、別の名前で残せなかった（保存の空きが無い）。元の文字列を消さない
     */
    _locked: new Map(),
    _read(key) {
        try { const raw = Disk.read('local', key); if (this._locked.get(key) === 'storage_unread') this._locked.delete(key); return raw; }
        catch (e) { console.error('BirdDB: could not read', key, e); this._locked.set(key, 'storage_unread'); return null; }
    },
    /** 上書きを止めている理由（画面の文の名前）。止めていなければ ''。key を省くと、どれか1つでも */
    lockReason(key) {
        if (this._outdated()) return 'page_outdated';
        return (key ? this._locked.get(key) : [...this._locked.values()].sort()[0]) || '';
    },

    /** 読めなかった保存データの元の文字列を残した名前 → { told: 利用者に知らせたか, count: 読めなかった記録の数（全体が読めなければ 0） } */
    _broken: new Map(),
    /** まだ知らせていないもの [{ name, count }]。1つにつき1度だけ返す */
    takeBroken() {
        const fresh = [...this._broken].filter(([, x]) => !x.told);
        fresh.forEach(([, x]) => { x.told = true; });
        return fresh.map(([name, { count }]) => ({ name, count }));
    },
    /** 読めない保存データは、上書きする前に、元の文字列を別の名前で残す。残せなければ、上書きを止める。知らせは、画面の用意ができてから app.js が出す（broken） */
    keepBroken(key, raw, count = 0) {
        const kept = key + '_broken';
        try {
            const same = Disk.names('local').find(k => k.startsWith(kept) && Disk.read('local', k) === raw);   // もう残してある（読むたびに写しを増やさない）
            const name = same || (Disk.read('local', kept) ? `${kept}_${Date.now()}` : kept);
            if (!same) Disk.write('local', name, raw);
            if (!this._broken.has(name)) this._broken.set(name, { told: false, count });
            this._locked.delete(key);
        } catch (e) { console.error('BirdDB: could not keep the unreadable data:', e); this._locked.set(key, 'storage_locked'); }
    },

    // ── 登録が変わったことの知らせ ── 登録を変える側は画面を描き直さない。保存すると、ここから画面（onChange で受ける側）へ届く
    _listeners: [],
    onChange(redraw) { this.on('changed', redraw); },
    /** 出来事を受ける: changed（中身が変わった）・read（サーバーの読みが届いた。引数はデモを作り終えたか）・broken（読めない保存があった）・written（保存した・断った）・
     *  leave・enter（モードが替わる前と後。モードごとの作業を持つ画面が、控えて開く）・leaving（登録から消える個体。渡せなければ、その理由）・maps（控えの家系図。足した結果） */
    on(event, fn) { this._listeners.push([event, fn]); },
    _emit(event, ...values) { return this._listeners.filter(([e]) => e === event).map(([, fn]) => fn(...values)); },
    _tellRead: () => BirdDB._emit('read', false),

    /** 登録の中身が変わった。このタブの保存は _put が呼ぶ。別のタブの変更と、ページの復元は app.js が呼ぶ */
    changed(mode = this.getMode()) {
        this._revisions[mode]++;   // 計画・健康評価の結果が、いまの登録と合っているかの目印
        if (mode === this.getMode()) this._announce();
    },
    _modeOf(key) { return Object.keys(this.MODES).find(m => this.MODES[m] === key); },
    /** 別の窓がこのブラウザの保存を書き替えた（key は書いた保存の名前。null は全部を消した） */
    storageChanged(key) { Object.keys(this.MODES).filter(m => key === null || key === this.MODES[m]).forEach(m => this.changed(m)); },
    /** 「戻る」で復元された画面: 登録はどちらも変わったかもしれない。モードは、画面に出ているもの（_currentMode）が正しい。ほかのページで替えた控えのほうを、それに合わせる（画面のほうを替えると、開いた入力の窓が、替わった先の登録に書く） */
    reopened() {
        Object.keys(this.MODES).forEach(m => this.changed(m));
        this._rememberMode(this._currentMode);
    },

    /** 画面へ知らせる。続けて何度変わっても、いまの処理が終わったあとに1回にまとめる */
    _announce() {
        if (this._announcing) return;
        this._announcing = true;
        Promise.resolve().then(() => { this._announcing = false; this._emit('changed'); this._emit('broken'); });
    },

    /** 登録を保存し、保存できなければ、その理由を知らせる。保存できたか */
    save(data, full) { return this._store(this.STORAGE_KEY, data, full); },

    /** 保存データを書く、ただ1つの口。書けたら ''、書けなければ理由（画面の文の名前）。理由は、呼ぶ側が決めつけずに、これをそのまま知らせる */
    write(key, value) {
        let no = this.lockReason(key);
        if (!no) try { Disk.write('local', key, JSON.stringify(value)); } catch (e) { console.error('BirdDB: could not write', key, e); no = 'storage_full'; }
        this._emit('written');
        return no;
    },

    /**
     * 更新日時は「中身が変わった」印（家系図・計算の結果・登録画面が、記録が変わったかをこれで見る）。どの道から保存しても、
     * 中身が変わったのに日時が同じ個体には、ここで付け直す。番号で引けなくなる・性別が替わる個体（登録していない祖先も）の、いままでの中身を返す（以前は、控えの取り込みが付けず、家系図が古い遺伝子型のまま残った）
     */
    _content(bird, besides = []) { return JSON.stringify(Object.entries(bird).filter(([k]) => k !== 'updatedAt' && !besides.includes(k)).sort()); },

    _stamp(key, data) {
        let old = null;
        try { old = this._parse(Disk.read('local', key))?.data; } catch (e) { /* 全体が読めない: load が元の文字列を残して知らせる */ }
        old = old || this._empty();
        const before = new Map(old.birds.map(b => [b.id, b])), at = new Date().toISOString();
        data.birds.forEach(b => {
            const was = before.get(b.id), same = !!was && this._content(was) === this._content(b);
            if (!b.updatedAt || (was && was.updatedAt === b.updatedAt && !same)) b.updatedAt = same && was.updatedAt || at;
        });
        const now = new Map([...data.kin, ...data.birds].map(b => [b.id, b])), ix = this._index(old);
        return [...old.birds, ...old.kin.filter(k => !k.blank)].filter(b => now.get(b.id)?.sex !== b.sex).map(b => this.mapBird(this._resolved(b, ix))).filter(b => b.dbId);
    },

    _store(key, data, full) {
        const no = this._put(key, data);
        if (no && typeof showToast === 'function') showToast(uiText(no === 'storage_full' && full || no), 'error');
        return !no;
    },

    /** 登録を書く。書けたら ''、書けなければ理由（write と同じ。知らせない） */
    _put(key, data, tell, counted) {
        const locked = this.lockReason(key);
        if (locked) return locked;
        this._tidy(data, tell, counted);
        this._countNumbers(data);
        // 番号で引けなくなる・性別が替わる個体の中身は、番号だけを書いてある家系図へ、消える前に渡す（まとめた記録は、まとめた先の中身）。空きが足りなければ、登録を書いて空いてからもう一度
        const at = new Set([...data.birds, ...data.kin].map(b => b.id)), leaving = this._stamp(key, data).filter(b => at.has(b.dbId) || !at.has(this._heir(data.joined, b.dbId, id => at.has(id))));
        const give = () => (leaving.length ? this._emit('leaving', leaving).find(Boolean) || '' : ''), refused = give(), no = this.write(key, data);
        if (no) return no;
        const lost = refused && give();
        if (lost && typeof showToast === 'function') showToast(uiText(lost), 'error');
        this.changed(this._modeOf(key));
        return '';
    },

    /** このアプリが付ける番号の頭（登録の個体・名前の分からない祖先） */
    ID: { bird: 'bird_', kin: 'kin_' },
    generateId() {
        return this.ID.bird + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    },

    CODE_PREFIX: { user: 'GF', demo: 'DEMO' },
    _sexCode(sex) { return { male: 'M', female: 'F' }[sex] || 'U'; },

    /** 使ったことのある番号の、その年の最大の次。番号を直した・消した個体の番号も使わない: 紙の血統書や足環に残っている番号が、別の鳥を指す */
    generateCode(sex, data = this.load()) {
        const head = this.CODE_PREFIX[this._currentMode] + String(new Date().getFullYear()).slice(-2);
        return this._codeText({ head, sex: this._sexCode(sex), n: (Number(data?.settings?.lastNumber?.[head]) || 0) + 1 });
    },

    /** 自動で付けるコードの形。書くのは _codeText、見分けるのは _codeParts だけ: 読んだものを書き直して同じ文字にならないコードは、利用者が付けたもの */
    _codeText({ head, sex, n }) { return `${head}${sex}${String(n).padStart(3, '0')}`; },
    _codeParts(code) {
        const [, prefix, year, sex, n] = /^([A-Z]+)(\d\d)([A-Z])(\d{3,9})$/.exec(code = nameKey(code).toUpperCase()) || [], parts = { prefix, head: prefix + year, sex, n: Number(n) };
        return Object.values(this.CODE_PREFIX).includes(prefix) && ['', ...GenoData.sexes()].some(s => this._sexCode(s) === sex) && this._codeText(parts) === code ? parts : null;
    },

    /** 自動で付ける番号の、使った最大を、年ごとに控える。数えるのはここだけ: どの道から保存しても _put が呼ぶ（登録・取り込み・祖先の控えのどれに書いてあっても） */
    _countNumbers(data, birds = [...data.birds, ...(data.kin || [])]) {
        const last = { ...data.settings?.lastNumber };
        birds.forEach(({ code }) => {
            const own = this._codeParts(code);
            if (own) last[own.head] = Math.max(Number(last[own.head]) || 0, own.n);
        });
        data.settings = { ...data.settings, lastNumber: last };
    },

    /** 登録の全個体（_resolved の形）。withSnapshot の中では、同じ答えを使い回す */
    getAllBirds() { return this._now().birds; },

    getBird(id) { return this._now().byId.get(id) || null; },

    /** 登録していない祖先（手で書いた祖先・登録から消した個体）。血縁と、同じ系統の続けがけの世代数を数えるためだけに要る */
    leftBirds() { return this._now().kin; },

    /** 登録の個体か、登録していない祖先の、1羽の記録。どちらにも無ければ null */
    recordOf(id) { const now = this.idNow(id); return this.getBird(now) || this.leftBirds().find(b => b.id === now) || null; },

    /** いまの番号。同じ鳥だと分かってまとめた記録の番号は、まとめた先（登録の joined）をたどる。番号は、別の窓や控えの家系図が、いつまでも持っている */
    idNow(id) { const { data, ix } = this._now(); return this._heir(data.joined, id, x => !!ix.get(x)); },
    /** joined をたどった先の番号。その番号の記録が（控えから戻って）居れば（here）、そこで止まる */
    _heir(joined, id, here) { const seen = new Set(); while (joined?.[id] && !here(id) && !seen.has(id)) { seen.add(id); id = joined[id]; } return id; },

    /**
     * 相（連鎖する座位の並べ方）の推定に使う、近い親子の記録 { id, birds }。親子のつながりで、推定が読みうる段（正本の phaseKinSteps）まで。登録から消した個体の控えも入れる。
     * bird は、登録画面で直している途中の記録でもよい（番号が無ければ、その場かぎりの番号を付ける）。送るのは、その場かぎりの番号・性別・羽色・遺伝子型・父母だけ
     */
    kinOf(bird) {
        return this.withSnapshot(() => {
            const { of, ancestor } = this.numbering(), own = { ...bird, id: bird.id || this.PLACE + 'new' };
            const up = b => ['sire', 'dam'].map(side => ancestor(b.pedigree?.[side] || b[side]?.id, side)), records = new Map(), young = new Map();
            [own, ...[...this.getAllBirds(), ...this.leftBirds()].filter(b => b.id !== own.id)].forEach(b => {
                const n = of(b.id), parents = up(b);
                records.set(n, { id: n, sex: b.sex, observed: this.lookOf(b), genotype: b.genotype || {}, pedigree: { sire: parents[0], dam: parents[1] } });
                parents.filter(Boolean).forEach(p => young.set(p, [...(young.get(p) || []), n]));
            });
            const id = of(own.id), near = new Set([id]);
            for (let step = 0, edge = [id]; step < GenoData.data().phaseKinSteps && edge.length; step++) {
                edge = edge.flatMap(n => [...Object.values(records.get(n)?.pedigree || {}), ...(young.get(n) || [])]).filter(n => n && !near.has(n) && near.add(n));
            }
            return { id, birds: [...near].map(n => records.get(n)).filter(Boolean) };
        });
    },

    /** 同じことの問い合わせ { genotype（届くまで null）, wait（答えの約束） }。登録が変わるまでは同じ答えを使い、つながらなかった分は次に聞き直す */
    _phases: new Map(),
    phases(bird) {
        const key = `${bird.id}|${this.stamp()}|${this.viewKey(bird)}`, known = this._phases.get(key);
        if (known) return known;
        const mine = { genotype: null };
        for (const old of this._phases.keys()) if (!old.includes(`|${this.stamp()}|`)) this._phases.delete(old);
        this._phases.set(key, mine);
        mine.wait = askServer(JSON.stringify({ action: 'phases', ...this.kinOf(bird) })).then(answer => (mine.genotype = answer.genotype)).catch(e => { this._phases.delete(key); throw e; });
        return mine;
    },

    /** 個体のいまの状態。'' は繁殖に使える。ほかは、繁殖計画の候補から外す（血統・一覧には残る） */
    isAway(bird) { return GenoData.data().awayStatuses.includes(bird?.status); },

    /** 登録に無い祖先の名前とコード。無ければ null */
    keptRef(id) { const b = this._now().ix.get(id); return b && (b.name || b.code) ? b : null; },

    addBird(bird) {
        const data = this.load();
        if (!data) {
            this.init();
            if (this.load()) return this.addBird(bird);
            this.save(this._empty());   // 保存できないブラウザ: 失敗を知らせて終わる（以前はここが終わらずに落ちた）
            return null;
        }

        // 登録から消した個体と同じ鳥だと利用者が答えたとき（relink）は、その番号で登録し、子孫の記録とのつながりを戻す
        // whole: 編集画面から戻すとき。画面は記録の全部を見せているので、消した欄・0 に直した欄を、前の記録で埋め戻さない
        const back = bird.relink && !data.birds.some(b => b.id === bird.relink) ? bird.relink : null;   // 別の窓で戻されていたら、同じ番号を2羽に付けない
        const newBird = this._newRecord(bird, back || this.generateId());
        const line = this._takeLine(newBird), gone = data.kin.find(k => k.id === newBird.id);
        data.birds.push(newBird);
        const ix = this._index(data);
        this._write(ix, [{ bird: newBird, line, shown: bird.shown, own: true, apart: bird.apart, force: bird.force }]);
        if (gone) { data.kin.splice(data.kin.indexOf(gone), 1); const lost = []; if (!bird.whole) this.tellKept(this._fill(ix, newBird, gone, lost), lost); if (gone.sex !== newBird.sex) this._swapMovedParents(ix, newBird.id); }
        this._applyLinks(ix, bird.links, newBird);
        return this.save(data) ? this.getBird(newBird.id) : null;
    },

    /** 登録の入力（遺伝子型と羽色は、サーバーの答え）から、保存する記録を作る（保存はしない）。data は、足す先の登録（まとめて足す間は、まだ保存していないもの） */
    _newRecord(bird, id, data) {
        return this._shape({ ...bird, id, code: bird.code || this.generateCode(bird.sex, data) });
    },

    /** 血統欄（親から曾祖父母まで）にこの個体が書かれている個体 */
    descendantsOnRecord(id) {
        return this.getAllBirds().filter(b => b.id !== id && Object.values(b.pedigree).includes(id));
    },

    /** この個体を祖先に持つ個体（登録済みと、登録していない祖先） */
    writersOf(id) { return [...this.descendantsOnRecord(id), ...this.leftBirds().filter(b => b.id !== id && Object.values(b.pedigree).includes(id))]; },

    PLACE: 'place:',   // 家系図の、名前の無い個体の番号の頭（FamilyMap.placedBirds）

    /** その場かぎりの通し番号。of(id) は番号、record(bird) は送る形（性別・羽色・遺伝子型・血統欄・近親の世代数だけ） */
    numbering() {
        // 登録に無い名前（家系図の画面で書いた祖先）は、同じ鳥の名前（nameKey）なら同じ番号。「不明」と書いた祖先は、記録に入れるとき（this._write）と家系図に置くとき（placedBirds）に、書いていないのと同じになっている
        const find = this.finder(), numbers = new Map(), number = k => { if (!numbers.has(k)) numbers.set(k, 'b' + (numbers.size + 1)); return numbers.get(k); };
        // at は、その名前が書いてある欄（sire_dam など）。雄の欄と雌の欄に同じ名前があっても、同じ1羽ではない
        const of = id => number('#' + id), ancestor = (id, at) => { if (!id) return null; const found = String(id).startsWith(this.PLACE) ? id : find(id, at); return found ? of(found) : number(GenoData.sexMark(GenoData.sexAt(at || 'sire')) + nameKey(id)); };
        const pedigree = bird => (bird.pedigree ? Object.fromEntries(Object.entries(bird.pedigree).map(([k, id]) => [k, ancestor(id, k)]).filter(([, n]) => n)) : undefined);
        const sideOf = bird => GenoData.sideOf(bird.sex);
        const record = bird => ({ id: bird.id == null ? undefined : ancestor(bird.id, sideOf(bird)) || of(bird.id), sex: bird.sex, inbreedingGen: bird.inbreedingGen || 0,
            genotype: bird.genotype || {}, observed: bird.observed || (bird.phenotype && typeof bird.phenotype === 'object' ? bird.phenotype : {}), pedigree: pedigree(bird), ...(bird.away || this.isAway(bird) ? { away: true } : {}) });
        return { of, ancestor, pedigree, record, sideOf };
    },

    // ── 「同じ鳥か」の規則 ── 名前・コード・手で書いた祖先の文字を比べるのは、どこでもこの3つを使う（送る番号は numbering）

    /** 「分からない」と書いた文字か（どの言語の画面でも）。同じ文字が2か所にあっても、同じ1羽ではない */
    isUnknownName(value) {
        const key = nameKey(value).replace(/^[(\[（]+|[)\]）]+$/g, '');
        return /^[\s?？\-‐-―−ー_.…・*/~〜xX×]*$/.test(key) || UNKNOWN_WORDS.has(key);
    },

    /** 登録に居ない祖先 kin と、この個体が同じ鳥でありうるか: 名前かコードが同じで、つないでもありえない親子（自分の祖先・子孫になる、先に生まれた子が居る）にならない */
    _maySame(ix, kin, { id, name, code, birthDate, pedigree }) {
        return this._callings({ name, code }).some(v => this.calls(v, kin)) && !Object.values(pedigree || {}).some(up => up && this._leads(ix, up, kin.id))
            && !(id && (this._leads(ix, id, kin.id) || this._leads(ix, kin.id, id))) && !this.writersOf(kin.id).some(b => this.bornAfter({ birthDate }, b));
    },

    /**
     * 登録から消した親や祖先のうち、名前か識別コードが同じもの。無ければ null。返す: {id, name, birds: その個体を祖先に持つ個体}。
     * 性別は、どちらかが分からなければ問わない
     */
    goneBird(bird) {
        const { ix, kin } = this._now(), open = s => !GenoData.isSexed(s);
        const ref = kin.find(k => !k.written && (open(k.sex) || open(bird.sex) || k.sex === bird.sex) && this._maySame(ix, k, bird));
        return ref ? { id: ref.id, name: birdTag(ref), birds: this.writersOf(ref.id) } : null;
    },

    /**
     * 手で書いた祖先のうち、この個体の名前・コードと同じ文字のもの。性別が決まるまでは、父の欄か母の欄かが決まらないので無し。
     * 返す: { text, ids, birds, sex }。無ければ null
     */
    handwrittenAncestor(bird) {
        const { sex } = bird;
        if (!GenoData.isSexed(sex)) return null;
        const { ix, kin } = this._now(), found = kin.filter(k => k.written && k.sex === sex && this._maySame(ix, k, bird));
        return found.length ? { text: found[0].name || found[0].code, ids: found.map(k => k.id), birds: [...new Map(found.flatMap(k => this.writersOf(k.id)).map(b => [b.id, b])).values()], sex } : null;
    },

    /** 「同じ鳥」と答えた祖先（goneBird の { id } か、handwrittenAncestor の { ids }）の記録を、登録した個体の記録にまとめる。保存はしない（登録と同じ1回の保存に入れる: 別々に保存すると、空きが足りないときに、登録だけ済んで血縁が切れる） */
    _applyLinks(ix, links, bird) {
        const lost = [];
        this.tellKept((links || []).flatMap(({ id, ids = [id] }) => { const kept = ids.map(i => ix.get(i)).filter(k => k && !ix.isBird(k.id)).flatMap(k => this._join(ix, k, bird, lost) || []); return id ? kept : []; }), lost);
    },

    /** 消した個体の記録から引き継いだ欄と、同じ鳥の前の記録にあったのに使わないもの（前の記録 → いまの記録）を言う */
    tellKept(kept, lost) { if (typeof showToast !== 'function') return; if (kept.length) showToast(uiText('note_kept').replace('{items}', () => kept.join(' / ')), 'info'); if (lost.length) showToast(uiText('note_unused').replace('{items}', () => lost.join(' / ')), 'info'); },

    /** 登録済みの個体や、登録から消した個体に、「同じ鳥」と答えた祖先をまとめてつなぐ（読み込みのあと）。pairs は [個体の番号, links の1つ] */
    linkAncestors(pairs) {
        const data = this.load(), ix = this._index(data);
        pairs.forEach(([id, link]) => { const bird = ix.get(id); if (bird) this._applyLinks(ix, [link], bird); });   // どこにも無くなった個体には、つながない
        return this.save(data);
    },

    /** 親の性別が変わった: 子の記録の父と母を入れ替える。もう一方の欄に、性別の合う個体が居る子は、入れ替えられないのでそのまま残す（一覧に ⚠️ が出る） */
    _swapMovedParents(ix, parentId) {
        const moved = ix.get(parentId).sex;
        if (!GenoData.isSexed(moved)) return;   // 性別が分からなくなっただけなら、親の欄は動かさない
        const fits = GenoData.sideOf(moved), now = GenoData.sideOf(GenoData.otherSex(moved));
        for (const child of ix.all()) {
            const other = ix.get(child[fits]);
            if (child[now] === parentId && !(other && !other.blank && other.sex === moved)) [child.sire, child.dam] = [child.dam, child.sire];
        }
    },

    updateBird(id, updates) {
        const data = this.load();
        const index = data.birds.findIndex(b => b.id === id);
        if (index === -1) return null;

        const { links, shown, apart, force, sire, dam, pedigree, ...given } = updates; updates = given;
        const old = this._index(data), oldSex = data.birds[index].sex, view = this._lineOf(data.birds[index], old);

        // コードを空にして保存したら、登録のときと同じく付け直す。自動で付けたコードの性別の文字（M・F・U）は、性別を直したら合わせる
        // （性別）画面が出す性別は、親の欄から読んだもののことがある（_sexOf）: 触っていなければ、記録に書いてあるままにする（読んだ性別を、確かめた性別にしない）
        if (updates.sex === this._sexOf(data.birds[index], old)) updates = { ...updates, sex: oldSex };
        const before = data.birds[index], coded = this._codeParts(before.code), sexNow = updates.sex ?? before.sex;
        if (updates.code === '') updates = { ...updates, code: this.generateCode(sexNow) };
        else if (coded && sexNow !== before.sex && (updates.code ?? before.code) === before.code && coded.prefix === this.CODE_PREFIX[this._currentMode] && coded.sex === this._sexCode(before.sex)) {
            const next = this._codeText({ ...coded, sex: this._sexCode(sexNow) });
            updates = { ...updates, code: data.birds.some(b => this.calls(next, { name: b.code })) ? this.generateCode(sexNow) : next };
        }

        const was = data.birds[index], now = data.birds[index] = this._shape({ ...was, ...updates });   // 更新日時は _stamp が付ける
        // 羽色か遺伝子型が変わったら、前の羽色に付いていた独自の名前は残さない
        if (updates.phenotype === undefined && this.viewKey(was) !== this.viewKey(now)) delete now.phenotype;

        const ix = this._index(data);
        if (sire !== undefined || dam !== undefined || pedigree) {
            const line = { ...(pedigree || view), ...(sire === undefined ? {} : { sire }), ...(dam === undefined ? {} : { dam }) }, idOf = v => (v && typeof v === 'object' ? v.id : v) || null;
            // 血統欄を渡されなければ、替わった親につながる祖先を外す。渡されたら（登録画面）、その値が利用者の入力
            this._write(ix, [{ bird: now, line: pedigree ? line : { ...this.dropReplacedParent({ ...line, sire: idOf(line.sire), dam: idOf(line.dam) }, view), sire: line.sire, dam: line.dam }, shown: shown || view, own: true, apart, force }]);
        }
        if (now.sex !== oldSex) this._swapMovedParents(ix, id);
        this._applyLinks(ix, links, now);

        return this.save(data) ? this.getBird(id) : null;
    },

    deleteBird(id) {
        const data = this.load();
        const index = data.birds.findIndex(b => b.id === id);
        if (index === -1) return false;
        // 誰かの祖先なら、登録していない祖先（kin）として残す: 名前・コード・遺伝子型・羽色・父母・近親の世代数。誰の祖先でもなければ、保存のときに外れる（_tidy）
        const bird = data.birds[index], kept = [...data.birds, ...data.kin].some(b => b.sire === id || b.dam === id);
        data.birds.splice(index, 1);
        if (kept) data.kin.push(this._kinShape(bird));
        return this.save(data, kept ? 'delete_full' : '');
    },

    searchBirds(criteria) {
        let birds = this.getAllBirds();
        if (criteria.sex) birds = birds.filter(b => b.sex === criteria.sex);
        if (criteria.lineage) birds = birds.filter(b => nameKey(b.lineage) === nameKey(criteria.lineage));
        if (criteria.query) {
            const q = nameKey(criteria.query), hit = v => nameKey(v).includes(q);
            birds = birds.filter(b => hit(b.name) || hit(b.code) || this._colourWords(b).some(hit) || (hit(getPhenotypeDisplay(b))));
        }
        return birds;
    },

    /** 検索で当てる羽色の名前: 独自の名前と、羽色の日本語・英語の名前（どの言語の画面でも、どちらでも探せる） */
    _colourWords(bird) {
        const def = GenoData.colour(bird.observed?.baseColor) || this.knownView(bird)?.name || {};
        return [bird.phenotype, def.ja, def.en].filter(Boolean);
    },

    /**
     * 個体の羽色の名前（いまの言語）。色のキーがあればその名前。定義に無い組み合わせは、
     * 記録に独自の名前（取り込んだファイルに書かれていたもの）があればそれ、無ければ遺伝子型から作った名前（前の版が保存した、作った名前も、いまの言語に替える）
     */
    phenotypeLabel(bird) {
        const stored = bird.phenotype || '';
        if (bird.observed?.baseColor || !bird.genotype) return this._nameOf(bird.observed) || stored;
        const view = this.view(bird, this._tellRead);
        return view?.name && (!stored || [view.name.ja, view.name.en].includes(stored)) ? this._nameOf({ baseColor: view.colour }, view.name) : stored;
    },

    /** 祖先の木（generations は本鳥を含む世代の数）。名前の分からない個体の先に祖先が居れば、間は {blank: true} にして先へ進む */
    getAncestors(id, generations = 3) {
        const { ix } = this._now();
        const build = (b, sex, gen) => {
            if (!b || gen <= 0) return null;
            const parents = { sire: build(ix.get(b.sire), 'male', gen - 1), dam: build(ix.get(b.dam), 'female', gen - 1) };
            if (ix.isBird(b.id)) return { bird: { id: b.id, name: b.name, code: b.code, sex: this._sexOf(b, ix), phenotype: b.phenotype, observed: b.observed, genotype: b.genotype }, ...parents };
            if (b.blank) return parents.sire || parents.dam ? { blank: true, sex, ...parents } : null;
            return { id: b.id, sex, unregistered: true, ...(b.name || b.code ? { name: b.name, code: b.code } : {}), ...parents };   // 名前の分からない番号は出さない
        };
        return ix.isBird(id) ? build(ix.get(id), '', generations) : null;
    },

    getOffspring(id) {
        const birds = this.getAllBirds();
        return birds.filter(b => [b.pedigree.sire, b.pedigree.dam].includes(id));
    },

    // ========================================
    // 循環参照検出（v7.0追加）
    // ========================================

    /** 親子の輪になる指定の知らせ */
    loopError(id, me) { return { error: uiText(id === me ? 'loop_self' : 'loop_descendant').replace('{name}', () => this.getBird(id)?.name || this.keptRef(id)?.name || id) }; },

    /** その個体の性別は、その欄（父・母・祖先）に合わないか。性別の分からない個体と、性別の決まらない欄（子）は、合わないとは言わない。この問いは、どの画面もここに聞く */
    wrongSex(bird, field) { const sex = GenoData.sexAt(field); return !!sex && GenoData.isSexed(bird?.sex) && bird.sex !== sex; },
    /** 祖先が、子孫と同じ日か、後に生まれているか。どちらかの生年月日が無ければ、言わない */
    bornAfter(ancestor, descendant) { return !!ancestor?.birthDate && !!descendant?.birthDate && ancestor.birthDate >= descendant.birthDate; },

    /**
     * 血統欄の、ありえない組み合わせ: 性別の合わない欄・自分自身の祖先の位置に居る個体・この個体より後に生まれた祖先・この個体より先に生まれた子。
     * 全部を [{error, field, key}] で返す（key は、同じ食い違いかを見比べる目印）。登録画面の保存も、取り込みの知らせも、ここに聞く
     */
    pedigreeProblems(currentBirdId, pedigree, birthDate) {
        return this.withSnapshot(() => {
            const out = [];
            Object.entries(pedigree || {}).filter(([, id]) => id).forEach(([field, id]) => {
                const bird = this.getBird(id), name = birdTag(bird || this.keptRef(id) || { name: id });
                const above = field.split('_').slice(0, -1).map((_, i, a) => a.slice(0, i + 1).join('_'));
                if (above.some(k => pedigree[k] === id) && (bird || !this.isUnknownName(id))) out.push({ key: `repeat|${field}|${id}`, field, error: uiText('ancestor_repeat', { name }) });
                if (!bird) return;
                if (this.wrongSex(bird, field)) out.push({ key: `sex|${field}|${id}`, field, error: uiText('ancestor_sex', { name, role: this.positionName(field) }) });
                if (this.bornAfter(bird, { birthDate })) out.push({ key: `date|${field}|${id}|${birthDate}`, field, error: uiText('ancestor_younger', { name, date: bird.birthDate }) });
            });
            if (currentBirdId) this.descendantsOnRecord(currentBirdId).filter(c => this.bornAfter({ birthDate }, c)).forEach(c =>
                out.push({ key: `child|${c.id}|${birthDate}`, field: '', error: uiText('child_older', { name: birdTag(c), date: c.birthDate }) }));
            return out;
        });
    },

    /** 登録の控え。登録を読めないときは null（空の控えを、書き出せたように見せない） */
    exportJSON() {
        const data = this.load();
        if (!data) return null;
        // 名前を付けて保存した家系図も控えに入れる（別の端末へ移すときに置き去りにしない）
        // デモの書き出しには、自分の家系図を入れない。どちらの登録の控えかも書く
        const maps = this.isDemo() ? [] : this.savedFamilyMaps();
        return JSON.stringify({ ...data, mode: this._currentMode, ...(maps.length ? { familyMaps: maps } : {}) }, null, 2);
    },

    /** 名前を付けて保存した家系図（読むのも書くのもここだけ）。読めないときは、上書きする前に元の文字列を残し、broken で知らせる。読めなかった理由は lockReason */
    savedFamilyMaps() {
        const raw = this._read(SAVED.MAPS);
        try {
            const maps = JSON.parse(raw || '[]');
            if (!Array.isArray(maps)) throw new Error('not a list');
            return maps;
        } catch (e) {
            this.keepBroken(SAVED.MAPS, raw);
            this._emit('broken');
            return [];
        }
    },

    /** 名前を付けて保存した家系図を書く。書けたら ''、書けなければ理由（write） */
    storeFamilyMaps(maps) { return this.write(SAVED.MAPS, maps); },

    /** ファイルの、登録していない祖先（kin）のうち、読めるもの。使わなかった欄は notes に足す */
    _readKin(kin, notes) {
        const plain = v => (v === null || v === undefined || typeof v === 'object' ? null : String(v));
        return (Array.isArray(kin) ? kin : []).filter(k => this.isBird(k) && plain(k.id)).map(k => {
            const unused = this.readFields(k, [...this.KIN, ...this.KIN_RARE]);
            if (unused.length) notes.push(this.noteOf(k, 'ignored', unused));
            if ((k.observed || k.phenotype) && !k.genotype) k.genotype = {};   // 羽色だけの祖先も、遺伝子型の読みを通す
            return this._kinShape({ ...k, sire: plain(k.sire), dam: plain(k.dam), written: k.written === true, blank: k.blank === true && k.written !== true });
        });
    },

    /** 記録の文字の欄 */
    WORDS: ['name', 'code', 'lineage', 'notes', 'birthDate', 'phenotype'],

    /** 1羽の記録として読める形か。登録のファイル・登録していない祖先・家系図のどれでも、ここで見る */
    isBird(b) {
        const isPlain = v => v === null || typeof v !== 'object';
        return isRecord(b) && (!b.genotype || isRecord(b.genotype)) && (!b.observed || (isRecord(b.observed) && Object.values(b.observed).every(isPlain)))
            && isPlain(b.sex) && this.WORDS.every(k => isPlain(b[k]));
    },

    /**
     * 外部のファイルの1羽の欄（遺伝子型と羽色のほか）を、記録の形にそろえる。登録のファイル・登録していない祖先・家系図の個体が、みなここを通る。
     * keys はあってよい欄、seat は家系図の位置で決まる性別（無ければ空）。使わなかった欄（と値）の一覧を返す
     */
    readFields(b, keys, seat = '') {
        ['id', ...this.WORDS].forEach(k => { if (['number', 'boolean'].includes(typeof b[k])) b[k] = String(b[k]); });   // 数字の名前は検索で落ちる。数字の ID は、画面から渡る ID と一致しない
        this.WORDS.forEach(k => { if (typeof b[k] === 'string') b[k] = b[k].trim(); });   // 前後の空白だけが違う名前・系統を、別のものにしない（登録画面・表と同じ）
        if (b.observed && b.observed.baseColor) b.observed.baseColor = String(b.observed.baseColor);
        const unused = this._unusedFields(b, keys), sex = this._sexWord(b.sex);
        if (sex === null) unused.push(`sex: ${brief(b.sex)}`);
        b.sex = sex;
        if (seat && GenoData.isSexed(b.sex) && b.sex !== seat) unused.push(`sex: ${b.sex}`);
        b.sex = seat || b.sex || this.RECORD.sex;
        return unused;
    },
    /** 取り込みの知らせの1件 { id（だれの話か）, kind（文は辞書の note_〈kind〉）, text }。取り込みのどの口も、この形で返す。文にするのは importNotes */
    noteOf: (b, kind, words = []) => ({ id: b.id, kind, text: (birdTag(b) || b.id || NONE.unknown) + (words.length ? ` (${words.join(', ')})` : '') }),
    /** 消した個体の記録と1つにしたことの知らせ（登録画面の tellKept と同じ中身）を、取り込みの知らせに足す口 */
    _noteKept(notes) { return (b, kept, lost) => { if (kept.length) notes.push(this.noteOf(b, 'kept', kept)); if (lost.length) notes.push(this.noteOf(b, 'unused', lost)); }; },
    /** サーバーが使わなかった、羽色の側の申告（refused。符号 → 書いてあった値）の知らせ */
    refusedNotes(b, refused) { return Object.entries(refused || {}).map(([code, value]) => this.noteOf(b, code, [value])); },
    /** 外部のファイルの生年月日を読んで、記録の形にそろえる。読めない日・今日より後の日は notes に足す */
    readBirth(b, notes) {
        const born = this.parseDate(b.birthDate);
        if (b.birthDate && !born) notes.push(this.noteOf(b, 'birth', [brief(b.birthDate)]));
        if (this.isLater(born)) notes.push(this.noteOf(b, 'later'));
        if (b.birthDate) b.birthDate = born;
    },

    /**
     * 外部のファイルの個体の遺伝子型と羽色を、サーバー（BirdRecord::import）で読んで入れる。
     * 答えは知らせの一覧（noteOf）
     */
    async readGenes(birds) {
        const answers = await this._askRecords(birds.map(bird => ({ do: 'import', bird }))), notes = [];
        birds.forEach((bird, i) => {
            this._take(bird, answers[i]);
            if (answers[i].clash) notes.push(this.noteOf(bird, 'clashing'));
            if (answers[i].unreadable.length) notes.push(this.noteOf(bird, 'unreadable', answers[i].unreadable));
            notes.push(...this.refusedNotes(bird, answers[i].refused));
        });
        return notes;
    },

    /** ファイルの個体にあってよい欄: 記録の欄だけ */
    get RECORD_KEYS() { return [...Object.keys(this.RECORD), ...Object.keys(this.RARE)]; },

    /**
     * 取り込む個体の、読み取れずに使わない欄（欄の名前や値の書き誤り）。黙って捨てると、血縁や「もう居ない」の印が消えたまま計算に使われる。
     * 状態の大文字・小文字と、数字で書いた世代数は、ここでそろえて使う
     */
    _unusedFields(b, keys) {
        const out = [], filled = v => v !== null && v !== undefined && v !== '';
        const extra = (o, allowed, at) => Object.keys(o || {}).filter(k => !allowed.includes(k) && filled(o[k])).forEach(k => out.push(`${at}${brief(k)}`));
        extra(b, keys, '');
        if (filled(b.pedigree)) {
            if (typeof b.pedigree !== 'object' || Array.isArray(b.pedigree)) { out.push('pedigree'); delete b.pedigree; }
            else extra(b.pedigree, Object.keys(this.createEmptyPedigree()), 'pedigree.');
        }
        if (b.observed) {
            extra(b.observed, ['baseColor', 'eyeColor', 'darkness', 'source'], 'observed.');
            if (typeof b.observed.eyeColor === 'string') b.observed.eyeColor = nameKey(b.observed.eyeColor);
            if (filled(b.observed.darkness)) {
                const read = this._darknessWord(b.observed.darkness);
                if (read === null) { out.push(`darkness: ${brief(b.observed.darkness)}`); delete b.observed.darkness; } else b.observed.darkness = read;
            }
        }
        if (filled(b.status)) {
            const status = nameKey(brief(b.status));
            if (GenoData.data().awayStatuses.includes(status)) b.status = status; else out.push(`status: ${brief(b.status)}`);
        }
        if (filled(b.inbreedingGen)) {
            const gen = this.readGenerations(b.inbreedingGen);
            if (gen !== null) b.inbreedingGen = gen; else { out.push(`inbreedingGen: ${brief(b.inbreedingGen)}`); delete b.inbreedingGen; }
        }
        return out;
    },

    /** 性別の言葉（CSV_WORDS: 全言語の名前・記号・m と f）→ 性別。大文字・全角でも読む。空は、何も言っていない（空）。読めなければ null。登録・表・家系図のどの取り込みも、ここで読む */
    _sexWord(value) {
        const key = nameKey(value);
        return key === '' ? '' : (Object.entries(CSV_WORDS.sexes).find(([word]) => nameKey(word) === key) || [])[1] ?? null;
    },

    /** 濃さ欄の言葉。大文字・全角でも読む。空と「不明」は、何も言っていない（空）。読めなければ null */
    _darknessWord(value) {
        return GenoData.data().darknessWords[nameKey(value)] ?? null;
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
            const bad = imported.birds.findIndex(b => !this.isBird(b));
            if (bad >= 0) return { success: false, error: `${uiText('import_invalid')} (birds #${bad + 1})` };
            // ID は文字列にそろえる（数字のままだと、画面から渡る ID と一致せず、編集も削除もできない）。同じファイルの中の重複は、先のものだけ読む
            const text = v => (v === null || v === undefined || v === '' ? null : typeof v === 'object' ? v : String(v)), inFile = new Set();
            const repeated = [], notes = [], albsNames = Object.fromEntries(Object.keys(ALBS_ELSEWHERE).map(n => [nameKey(n), true]));
            const counted = new Set(imported.birds.filter(b => Object.hasOwnProperty.call(b, 'inbreedingGen')).map(b => String(b.id)));   // 世代数の書いてある個体
            imported.birds = imported.birds.filter(b => {
                const unused = this.readFields(b, this.RECORD_KEYS);
                b.id = text(b.id) || this.generateId();
                if (unused.length) notes.push(this.noteOf(b, 'ignored', unused));
                if (isRecord(b.pedigree)) Object.keys(b.pedigree).forEach(k => { b.pedigree[k] = text(b.pedigree[k]); });
                ['sire', 'dam'].forEach(side => { if (isRecord(b[side])) b[side].id = text(b[side].id); else if (b[side]) b[side] = text(b[side]); });
                if (!b.name) { if (mode !== 'update') notes.push({ ...this.noteOf(b, 'nameless'), id: null }); return false; }   // 名前は、登録画面・表と同じに、必ず要る
                if (inFile.has(b.id)) { repeated.push(birdTag(b)); return false; }
                inFile.add(b.id);
                if (!b.observed?.baseColor && typeof b.phenotype === 'string' && albsNames[nameKey(b.phenotype)]) notes.push(this.noteOf(b, 'twoNames', [b.phenotype]));
                this.readBirth(b, notes);
                return true;
            }).map(b => this._shape(b));
            const ids = new Set(imported.birds.map(b => b.id));
            const known = (this.load()?.birds || []).filter(b => ids.has(b.id)).map(b => this._shape(b));
            const left = this._readKin(imported.kin, notes), lost = (Array.isArray(imported.kin) ? imported.kin.length : imported.kin ? 1 : 0) - left.length;
            if (lost && mode !== 'update') notes.push({ id: null, kind: 'ignored', text: `kin × ${lost}` });
            imported.birds.forEach(b => { b.code = b.code || known.find(k => k.id === b.id)?.code || ''; });   // コードの書いてない個体は、登録で付けたコードのまま（違いに数えない）
            const { answer: said, failed } = await this._askInMode(() => Promise.all([this.readGenes([...imported.birds, ...left.filter(k => k.genotype)]), this.readGenes(known)]));   // 消した個体の遺伝子型も、同じ読み方を通す
            if (failed) return failed;
            notes.push(...said[0]);
            const registered = new Map(known.map(b => [b.id, b]));
            const currentData = this.load() || this._empty();

            const theirs = { birds: imported.birds.map(b => ({ ...b })), kin: left.map(k => ({ ...k })) }, tidied = this._tidy(theirs);   // ファイルだけで組み立てた登録。いまの登録と比べる
            const tellLoops = list => list.forEach(x => notes.push(this.noteOf(x.bird, 'loop')));
            tellLoops(tidied.loops);
            const familyMaps = imported.familyMaps;
            delete imported.familyMaps;
            const existingIds = new Set(currentData.birds.map(b => b.id));
            const updating = mode === 'update', newBirds = updating ? [] : imported.birds.filter(b => !existingIds.has(b.id));
            // 登録済みの個体: 中身が違うものは changed に数え、mode が 'update' のときだけファイルの中身に替える
            const incoming = new Map(imported.birds.filter(b => existingIds.has(b.id)).map(b => [b.id, b])), ours = this._index(currentData), file = this._index(theirs);
            const bare = bird => this._content(bird, ['sire', 'dam', 'pedigree']);
            // 祖先は、たどれる分まで比べる。祖父母より上でファイルに書いてない位置は、「居ない」ではなく「書いていない」
            const differs = id => {
                const a = this._lineOf(ours.get(id), ours), b = this._lineOf(file.get(id), file);
                return Object.keys(a).some(k => { const x = ours.get(a[k]), y = file.get(b[k]); return x && y ? !(x.id === y.id && !x.written && !y.written) && !(y.written && this._find(ours, y.name || y.code, GenoData.sideOf(y.sex)) === x) && !(y.written && this.calls(y.name || y.code, x)) : !!y || (!!x && !k.includes('_')); });
            };
            const changed = [...incoming.keys()].filter(id => registered.has(id) && (bare(registered.get(id)) !== bare(file.get(id)) || differs(id))).filter(id => !updating || id in agreed);
            const old = new Map(currentData.birds.map(b => [b.id, b])), version = id => old.get(id).updatedAt || '';
            const swap = new Set(updating ? changed.filter(id => agreed[id] === version(id)) : []), open = changed.filter(id => !swap.has(id)), newer = open.filter(id => (old.get(id).updatedAt || '') > (incoming.get(id).updatedAt || ''));
            currentData.birds = [...currentData.birds.map(b => (swap.has(b.id) ? { ...incoming.get(b.id) } : b))];
            this._countNumbers(currentData, imported.birds);   // ファイルに書いてあるコードの番号は、コードの無い個体に付けない
            newBirds.forEach(b => { const bird = this._newRecord(b, b.id, currentData); this._countNumbers(currentData, [bird]); currentData.birds.push(bird); });
            // 足した・置き換えた個体の祖先を書く。ファイルの kin のうち、その祖先にあたるものも
            const fresh = currentData.birds.filter(b => swap.has(b.id) || !existingIds.has(b.id)), above = this._above(file, fresh.map(b => b.id));
            const says = fresh.map(bird => ({ bird, line: this._takeLine(bird), own: true, over: swap.has(bird.id) && swap })), ix = this._index(currentData), alias = new Map(), kin = left.filter(k => above.has(k.id));
            kin.forEach(k => {
                const alone = { ...k, sire: null, dam: null }, had = !k.written && ix.get(k.id), mine = k.written ? this._who(ix, { name: k.name, code: k.code }, GenoData.sideOf(k.sex)) : had || ix.add(alone);
                if (had && !ix.isBird(k.id)) { const lost = []; this._noteKept(notes)(mine, this._fill(ix, mine, alone, lost), lost); }   // もう居る祖先: 空いている欄だけを埋める（読む順番で、記録が変わらない）
                alias.set(k.id, mine.id);
                says.push({ bird: mine, line: { sire: k.sire, dam: k.dam }, over: updating && swap });
            });
            const here = v => (v && typeof v === 'object' ? { ...v, id: alias.get(v.id) || v.id } : alias.get(v) || v);
            says.forEach(x => { x.line = Object.fromEntries(Object.entries(x.line).map(([k, v]) => [k, here(v)])); });
            const wrote = this._write(ix, says);
            swap.forEach(id => { if (old.get(id).sex !== incoming.get(id).sex) this._swapMovedParents(ix, id); });
            tellLoops(wrote.loops);
            wrote.unused.forEach(x => notes.push(this.noteOf(x.bird, 'ignored', [`${this.positionName(x.field)}: ${this._now().ix.get(x.id)?.name || theirs.birds.find(b => b.id === x.id)?.name || x.id}`])));
            if (isRecord(imported.joined)) currentData.joined = { ...Object.fromEntries(Object.entries(imported.joined).filter(([, id]) => typeof id === 'string')), ...currentData.joined };   // 控えの家系図は、まとめる前の番号で書いてあることがある
            // 控えで使ったコードの番号も使用済みにする（消した個体のコードを、別の個体に付け直さない）
            const used = isRecord(imported.settings?.lastNumber) ? imported.settings.lastNumber : {}, last = currentData.settings?.lastNumber || {};
            if (!updating && Object.keys(used).length) currentData.settings = { ...(currentData.settings || {}), lastNumber: { ...last, ...Object.fromEntries(Object.entries(used).map(([k, n]) => [k, Math.max(Number(last[k]) || 0, Number(n) || 0)])) } };
            const no = this._put(this.STORAGE_KEY, currentData, this._noteKept(notes), counted);
            if (no) return { success: false, error: uiText(no) };
            // 控えの家系図は、family.js が読んで足す。知らせは、登録の個体と同じ一覧に入れる
            const maps = updating ? {} : Object.assign({}, ...await Promise.all(this._emit('maps', familyMaps)));
            // 知らせるのは、実際に書いた個体の分だけ（置き換えを断った個体は、登録のまま変わっていない）
            const written = new Set([...newBirds.map(b => b.id), ...swap, ...kin.flatMap(k => [k.id, alias.get(k.id)])]), told = [...notes.filter(n => n.id === null || written.has(n.id)), ...(maps.notes || [])];
            return { success: true, count: newBirds.length, touched: [...newBirds.map(b => b.id), ...swap], ...maps, notes: told, mode, existing: incoming.size, replaced: swap.size, changed: open.length, versions: Object.fromEntries(open.map(id => [id, version(id)])),
                changedNames: open.map(id => birdTag(old.get(id))), newer: newer.length, repeated };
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

    /** 見出しの行 → 欄の名前（知らない見出しは null） */
    csvColumns(heads) {
        const known = new Map(Object.entries(CSV_WORDS.columns).reverse().map(([label, field]) => [nameKey(label), field]));
        return heads.map(h => known.get(nameKey(h)) || null);
    },

    /**
     * CSV の個体を足す（見本の CSV と、同じ言語で書き出した CSV を読む）。遺伝子型の欄は無いので、全座位を「不明」として記録する。
     * 登録済みの ID の行は足さない。名前・性別・羽色のどれかが読めない行は足さずに、行の番号を返す
     */
    async importCSV(text) {
        const rows = this.parseCSV(text);
        // 見出しの言葉の表は CSV_WORDS（index.php。全言語のものを読む。先に書いてあるものを優先）。名前と同じ読み方（nameKey）で照らす: 全角・半角カナ・絵文字の印（♂️）・空白の違いで、行を落とさない
        const lower = v => nameKey(v), spelled = table => Object.fromEntries(Object.entries(table).reverse().map(([k, v]) => [lower(k), v]));
        const colourKeys = spelled(LABEL_TO_KEY), albsNames = spelled(ALBS_ELSEWHERE);
        const own = (table, k) => (Object.prototype.hasOwnProperty.call(table, k) ? table[k] : undefined);   // 表の値が「constructor」などでも、組み込みの名前に当てない
        const columns = this.csvColumns(rows[0]);
        const ignoredColumns = rows[0].filter((h, k) => !columns[k] && h.trim() !== '' && rows.slice(1).some(cells => (cells[k] || '').trim() !== '')).map(h => brief(h.trim()));
        if (!['name', 'sex', 'colour'].every(c => columns.includes(c))) return { success: false, error: uiText('import_invalid') };
        const loci = Object.keys(GenoData.data().loci), skipped = [], notes = [], sameIds = [], touched = [];
        let count = 0, existing = 0;
        const read = rows.slice(1).map((cells, i) => {
            if (cells.every(c => c.trim() === '')) return null;
            const row = { line: i + 2 };
            columns.forEach((c, k) => { if (c && !row[c]) row[c] = (cells[k] || '').trim().replace(/(^|[;\t\r\n])'(?='*[=+\-@\t\r])/g, '$1'); });
            row.darknessRead = this._darknessWord(row.darkness || '');
            row.eyeColor = lower(row.eyeColor || '');
            const sex = this._sexWord(row.sex);
            const colour = GenoData.colour(row.colour) ? row.colour : own(colourKeys, lower(row.colour));
            return { row, sex, colour, kind: row.name && sex && colour ? [sex, colour, row.darknessRead, row.eyeColor].join(' ') : '' };
        }).filter(Boolean);
        // 記録は性別・羽色・濃さ欄・眼の色だけで決まるので、組ごとに1回だけサーバーに聞く
        const kinds = new Map(read.filter(r => r.kind).map(r => [r.kind, { sex: r.sex, known: {}, unknown: loci, colour: r.colour, darkness: r.row.darknessRead, eyeColor: r.row.eyeColor }])), records = {};
        // 濃さは、記録のダークの遺伝子型（登録の個体は、読んだ答えから引く）
        const darkness = b => GenoData.darknessOf(this.knownView(b)?.recorded) || 'none', mine = columns.includes('darkness');
        const { failed } = await this._askInMode(async () => {
            (await this.recordsFromForm([...kinds.values()])).forEach((r, i) => { records[[...kinds.keys()][i]] = r; });
            if (mine) await this.views([...this.getAllBirds(), ...read.filter(r => records[r.kind]?.genotype).map(r => ({ sex: r.sex, ...records[r.kind] }))]);
        });
        if (failed) return failed;
        const data = this.withSnapshot(() => {
            const d = this.load() || this._empty();
            this._countNumbers(d, read.map(r => r.row));   // 表に書いてあるコードの番号は、コードの無い行に付けない
            const before = new Set(d.birds.map(b => b.id)), ids = new Set(before);
            // ID の無い行: 取り込む前の登録に、同じ個体が居れば登録済み。コードがあれば名前・コード・性別、無ければコードのほかの全部の欄（コードは登録のときに付く）で見る
            // 同じファイルの同じ行どうしは、別の個体として足す
            const face = (b, coded) => JSON.stringify([b.name, b.sex, ...(coded ? [b.code] : ['', b.lineage, b.notes, b.birthDate, b.observed?.baseColor, mine ? darkness(b) : ''])].map(lower));   // 同じ文字かは、名前と同じ読み方で見る
            const faces = new Map();   // 同じ中身の個体の数（同じ中身の兄弟3羽のうち、登録に居るのが1羽なら、足りない2羽を足す）
            d.birds.forEach(b => [face(b, true), face(b, false)].forEach(f => faces.set(f, (faces.get(f) || 0) + 1)));
            const met = f => { const n = faces.get(f) || 0; if (n) faces.set(f, n - 1); return n > 0; };
            read.forEach(({ row, sex, colour, kind }) => {
                if (row.id && ids.has(row.id)) { if (before.has(row.id)) existing++; else sameIds.push(row.line); return; }
                const record = JSON.parse(JSON.stringify(own(records, kind) || { error: true }));
                if (record.error) { skipped.push(row.line); return; }
                if (!row.id && met(face({ ...row, sex, birthDate: this.parseDate(row.birthDate), observed: record.observed, genotype: record.genotype }, !!row.code))) { existing++; return; }
                const at = { ...row, id: row.id || this.generateId(), name: `${row.name} #${row.line}`, code: '' };   // 知らせには、行の番号も書く
                notes.push(...this.refusedNotes(at, record.refused));
                if (row.darknessRead === null) notes.push(this.noteOf(at, 'ignored', [`darkness: ${brief(row.darkness)}`]));
                if (own(albsNames, lower(row.colour))) notes.push(this.noteOf(at, 'twoNames', [row.colour]));
                this.readBirth(at, notes);
                const bird = this._newRecord({ name: row.name, code: row.code, sex, lineage: row.lineage, notes: row.notes,
                    birthDate: at.birthDate,
                    genotype: record.genotype, observed: record.observed }, at.id, d);
                this._countNumbers(d, [bird]);
                d.birds.push(bird); ids.add(bird.id); touched.push(bird.id); count++;
            });
            return d;
        });
        const no = count ? this._put(this.STORAGE_KEY, data, this._noteKept(notes)) : '';
        if (no) return { success: false, error: uiText(no) };
        return { success: true, count, touched, skipped, existing, notes, sameIds, ignoredColumns };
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
    isLater(day) { return !!day && day > localDate(new Date()); },


    /** デモの登録を、最初の状態に戻す。戻せたら true（つながらないときは、いまの登録のまま） */
    async resetDemoData() {
        if (!this.isDemo()) return false;
        let birds;
        try { birds = await (this.ready = whileAsking(this.demoBirds())); } catch (e) { showToast(askFailure(e), 'error'); return false; }
        return this._storeDemo(birds);
    },

    getStats() {
        const birds = this.getAllBirds();
        const males = birds.filter(b => b.sex === 'male').length;
        const females = birds.filter(b => b.sex === 'female').length;
        const lineages = [...new Map(birds.filter(b => b.lineage).reverse().map(b => [nameKey(b.lineage), b.lineage])).values()].reverse();
        return { totalBirds: birds.length, males, females, lineages };
    }
};

BirdDB._claim();
BirdDB.init();

/**
 * v7.3.20: 鳥の表現型表示名を動的に取得
 * 羽色の記録から、いまの言語の名前を作る
 */
function getPhenotypeDisplay(bird) {
    return BirdDB.phenotypeLabel(bird) || NONE.unknown;
}

/** 祖先の欄（field）の文字に当てはまる個体。番号・「名前 (コード)」・コード・名前の順に見て、当てはまった段の個体を返す。2羽以上なら、欄の性別に合うものを先に取る */
function ancestorMatches(text, field) {
    // 名前だけが同じ、欄と逆の性別の個体は別の鳥。黙って結ぶと、性別が合わないと断られて、祖先の名前を書けない
    const same = name => BirdDB.calls(text, { name }), all = [...BirdDB.getAllBirds(), ...BirdDB.leftBirds().filter(k => !k.written)];   // 手で書いた祖先は、書いた文字のまま BirdDB が見分ける
    const list = [b => same(b.id), b => same(birdTag(b)), b => same(b.code), b => same(b.name) && !(field && BirdDB.wrongSex(b, field))].map(fits => all.filter(fits)).find(l => l.length) || [];
    const fitting = list.filter(b => b.sex === GenoData.sexAt(field));
    return list.length > 1 && field && fitting.length ? fitting : list;
}

/** 外部のファイルの個体の、読めなかったところの知らせ（登録の取り込みと家系図のファイルで同じ文） */
function importNotes(notes) {
    return [...new Set(notes.map(n => n.kind))].map(kind => uiText('note_' + kind).replace('{today}', localDate(new Date()))
        .replace(/\{birds\}|\{items\}/, () => shortList([...new Set(notes.filter(n => n.kind === kind).map(n => n.text))], ', ', 10)));
}

/** 確認の文に出す個体の名前 */
const namesOf = birds => shortList(birds.map(b => birdTag(b)));

/**
 * 親子の組 [子, 父, 母] のうち、遺伝として成り立たないもの。登録も家系図も、ここから genetics.php に聞く（つながらなければ例外）。
 * 個体は mapBird の形で、記録のまま送る（羽色から遺伝子型を補わない: 羽色しか分からない親は、隠れたスプリットを持ちうる）。居ない親は null で、何も分からない個体として聞く。
 * 答えは { child, possible（不完全浸透で説明がつく）, text }。1羽ずつなら成り立つ子たちが、同じ父母からそろっては生まれないときは { child: null, … }。
 * others は、きょうだいとして合わせて見るだけの組（1羽ずつの答えは出さない）
 */
async function familyConflicts(trios, others = []) {
    const size = GenoData.data().maxOffspring, record = (b, sex) => ({ sex, observed: b?.observed || {}, genotype: b?.genotype || {} });
    const seen = new Map(), no = b => { const key = b.id || b; if (!seen.has(key)) seen.set(key, seen.size); return seen.get(key); }, litters = new Map(), out = [];
    [...trios, ...others].forEach(([c, s, d]) => {
        if (!s || !d) return;
        const key = `${no(s)} ${no(d)}`, litter = litters.get(key) || { s, d, young: new Map() };
        if (!litter.young.has(no(c))) litter.young.set(no(c), c);
        litters.set(key, litter);
    });
    const broods = [...litters.values()].map(({ s, d, young }) => ({ s, d, young: [...young.values()] })).filter(b => b.young.length > 1);
    const child = c => record(c, c.sex || 'unknown'), names = loci => loci.map(l => locusLabel(l)).join(', ');
    for (let i = 0; i < Math.max(trios.length, broods.length); i += size) {
        const some = trios.slice(i, i + size), many = broods.slice(i, i + size);
        const answer = await askServer(JSON.stringify({ action: 'checkConsistency', trios: some.map(([c, s, d]) => ({ sire: record(s, 'male'), dam: record(d, 'female'), child: child(c) })),
            broods: many.map(b => ({ sire: record(b.s, 'male'), dam: record(b.d, 'female'), children: b.young.map(child) })) }));
        answer.results.forEach((r, j) => {
            if (r.consistent !== false) return;
            const [c, ...parents] = some[j], hidden = r.nonPenetranceLoci || [];
            out.push({ child: c, possible: r.loci.every(l => hidden.includes(l)), text: `${birdTag(c)} ← ${parents.filter(Boolean).map(birdTag).join(' × ')}: ${names(r.loci)}${hidden.length ? ` (ℹ️ ${uiText('fam_non_penetrance')})` : ''}` });
        });
        answer.broods.forEach((loci, j) => {
            if (loci.length) out.push({ child: null, possible: false, text: uiText('brood_conflict').replace('{names}', () => namesOf(many[j].young)).replace('{parents}', () => `${birdTag(many[j].s)} × ${birdTag(many[j].d)}`).replace('{loci}', () => names(loci)) });
        });
    }
    return out;
}
