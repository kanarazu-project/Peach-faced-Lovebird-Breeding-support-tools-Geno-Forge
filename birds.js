/**
 * Agapornis Geno-Forge
 * 個体データベース管理（localStorage）
 *
 * デモの登録: 家系 A・B は遺伝子型を記録した家系、C は家系推定の練習用（羽色と血統だけ。遺伝子型は推論する）
 *
 * 記録の読み方（座位の遺伝子型・羽色の名前・外部のファイルの記録の受け入れ）は genetics.php の BirdRecord にある。
 * ここは記録を infer.php の records に送り、返った読みを覚えて表示に渡し、返った記録を保存するだけ
 */
'use strict';

/** 選ぶ欄で、繁殖に使えない個体に付ける印（休ませている・譲った・死んだ） */
const statusTag = b => (BirdDB.isAway(b) ? ` [${uiText('status_' + b.status)}]` : '');
/** 登録した個体を選ぶ欄の1行。more: 羽色のうしろに足すもの */
const birdLine = (b, more = '') => `${birdTag(b)} - ${getPhenotypeDisplay(b)}${more}${statusTag(b)}`;

/** 表計算ソフトが式として読む値（= + - @ で始まる）の前に付ける ' と、その外し方。区切りが ; の地域の表計算では、欄の途中の「;」「タブ」の後ろも欄の先頭になるので、そこにも付ける。見分けの決まりは、この2つの定数だけ */
const CSV_RISKY = "'*[=+\\-@\\t\\r]", CSV_START = '(^|[;\\t\\r\\n])';
const csvGuard = value => String(value).replace(new RegExp(`${CSV_START}(?=${CSV_RISKY})`, 'g'), "$1'");
const csvUnguard = text => text.replace(new RegExp(`${CSV_START}'(?=${CSV_RISKY})`, 'g'), '$1');

/** 使わなかった値・欄の名前を、知らせに出す短い文字にする */
const brief = v => firstChars(typeof v === 'object' ? '…' : v, GenoData.data().briefChars);

/** 「分からない」と読む言葉（名前の欄に書いてあっても、名前ではない）。辞書の「不明」（全言語）と、ほかの言い回し */
const UNKNOWN_WORDS = new Set([...CSV_WORDS.unknown.map(nameKey), '不詳', '未詳', '未確認', 'わからない', '分からない', '無し', 'なし', 'not known', 'n/a', 'na', 'none', 'inconnue', 'sconosciuto', 'sconosciuta', 'desconocida',
        'desconhecida', 'ไม่รู้', 'hindi alam', '不明♂', '不明♀']);

const BirdDB = {
    /** モード → その登録を保存する名前。モードの一覧も、ここだけ */
    MODES: { user: SAVED.USER, demo: SAVED.DEMO },
    isMode(mode) { return Object.keys(this.MODES).includes(mode); },
    /** 自分の登録（見本でないほう）のモードの名前 */
    OWN: 'user',
    /** 見本の登録か（mode を省くと、いま見ている登録） */
    isDemo(mode = this._currentMode) { return mode !== this.OWN; },
    _MODE_KEY: SAVED.MODE,
    /** デモの個体を作った、アプリの部品の印。部品（デモの記録・羽色の読み）が替わったら、保存済みのデモを作り直す */
    get DEMO_BUILD() { return APP_BUILD; },

    OLDEST_BIRTH: '1950-01-01',   // これより前の生年月日は、年の打ち間違いとして断る

    _currentMode: 'user',

    get STORAGE_KEY() {
        return this.MODES[this._currentMode];
    },

    // ========================================
    // モード管理
    // ========================================

    /** いまの登録の版（モードと、登録が変わった回数）。計画・健康評価・血統書が、出したときの登録のままかを見る */
    stamp() { return `${this.getMode()}:${this._revisions[this.getMode()] || 0}`; },
    _revisions: {},   // モード → 変わった回数（見ていないほうの登録も、変わったら進める）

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
        this._emit('enter');
        this._announce();   // 替えた先の保存データが読めなかったときの知らせ（broken）も、ここから出る
        if (!this.needsServer()) return;
        await this._prepare();
    },

    /** 選んだモードを残す。このタブの選択（sessionStorage）を優先して読む: 別のタブで切り替えても、再読み込みでこのタブのモードが替わらない */
    _rememberMode(mode) {
        try { Disk.write('session', this._MODE_KEY, mode); Disk.write('local', this._MODE_KEY, mode); } catch (e) { console.warn('[BirdDB] mode not kept:', e.message); }
    },
    _savedMode() {
        try { return Disk.read('session', this._MODE_KEY) || Disk.read('local', this._MODE_KEY); } catch (e) { return null; }
    },

    /** このブラウザに書き込めるか（保存の禁止・容量の不足）。書けないと、登録しても残らない */
    _canStore() {
        try { Disk.write('local', SAVED.PROBE, '1'); Disk.drop('local', SAVED.PROBE); return true; } catch (e) { return false; }
    },

    init() {
        const savedMode = this._savedMode();
        if (this.isMode(savedMode)) {
            this._currentMode = savedMode;
        }
        // この窓のモードを、この窓の控えに残す。残さないと、別の窓で切り替えたあとの読み込み直しで、この窓まで替わる
        try { Disk.write('session', this._MODE_KEY, this._currentMode); } catch (e) { /* 控えられなくても使える */ }
        if (!this.load()) this._put(this.STORAGE_KEY, this._empty());   // 書けなくても、ここでは知らせない（受け手はまだ居ない。画面ができたら、帯 #storageBlocked が理由を出し続ける）

        if (this.needsServer()) this._prepare();

        console.log('[BirdDB] Initialized, mode:', this._currentMode, ', birds:', this.getAllBirds().length);

        return this;
    },

    /** デモの個体を、サーバーに聞いて作る必要があるか */
    needsServer() {
        return this.isDemo() && !this._demoMade(this.load());
    },
    /** その登録は、いまの部品で作ったデモか */
    _demoMade(data) { return !!data?.birds.length && data.settings?.demo?.build === this.DEMO_BUILD; },

    /**
     * 保存データの用意: デモの個体を作る。開いたときと、モードを切り替えたときに呼ぶ。
     * つながらなければ、知らせて何も変えない（次に開いたときに、もう一度行う）。作れたら read で知らせる
     */
    _prepare(quiet = false) {
        return this.ready = (async () => {
            await pageReady();   // 知らせと覆いは、画面ができてから
            // 自分で繰り返すとき（quiet）は、作業のじゃまをしないように覆わない
            const cover = quiet ? job => job : whileAsking;
            try { await cover(this.initDemoData()); }
            catch (e) { console.warn('[BirdDB] not prepared:', e.message);
                if (!quiet) this._emit('notice', askFailure(e), 'error');
                retryLater('prepare', e, () => this._prepared(true));   // つながるまで、自分で繰り返す
            }
            if (this.isDemo() && !this.needsServer()) this._emit('read', true);   // 待つ間に自分の登録へ替わったら、知らせない
        })();
    },
    /** いま行っている用意（終わっていれば、済んだ約束）。書くのは _prepare だけで、断られることは無い */
    ready: Promise.resolve(),

    /** 保存データの用意ができているか。まだなら、もう一度行う */
    async _prepared(quiet = false) {
        await this.ready;   // いま作っている途中なら、それを待つ（同じ用意を2つ走らせない）
        if (!this.needsServer()) return true;
        await this._prepare(quiet);
        return !this.needsServer();
    },

    /** デモの個体。遺伝子型のある個体の羽色は、サーバーが遺伝子型から導く */
    async demoBirds() {
        const demo = this._generateDemoBirds();   // 記録の形は、取り込みと同じにそろえる（控えを読み戻しても、記録が変わらない）
        (await this._askRecords(demo.map(bird => ({ do: bird.observed ? 'import' : 'colour', bird: this._asWritten(bird) })))).forEach((answer, i) => this._take(demo[i], answer));
        return demo;
    },

    /** 何も無い登録 */
    _empty() { return { birds: [], kin: [], settings: {} }; },

    /** デモの登録を書く。settings.demo: 作った部品の印と、家系（作ったときの系統の欄）ごとの、作った個体の番号（ここに無い個体は、利用者が足したもの） */
    _storeDemo(demo, { birds, kin, settings, joined, formerly } = this._empty()) {
        const families = {};
        demo.forEach(b => (families[b.lineage] ||= []).push(b.id));
        return this._store(this.MODES.demo, { birds: [...demo.map(b => this._shape(b)), ...birds], kin, joined, formerly, settings: { ...settings, demo: { build: this.DEMO_BUILD, families } } });
    },

    /** デモの登録を作り直す。利用者がデモに足した個体は、部品が替わっても残す */
    async initDemoData() {
        const key = this.MODES.demo;
        const demo = await this.demoBirds();
        // 待つ間に足した・直した・消した個体を元に戻さないように、答えが届いてから読む
        const read = () => { try { return this._parse(this._read(key))?.data; } catch (e) { return null; } };
        const now = read();
        if (this._demoMade(now)) return;   // 待つ間に、ほかの問い合わせか別の窓が作り終えた: 直したデモを元に戻さない
        const made = new Set([...Object.values(now?.settings?.demo?.families || {}).flat(), ...demo.map(b => b.id)]), mine = (now?.birds || []).filter(b => !made.has(b.id));   // その祖先（kin）も残す。使われないものは、保存のときに外れる
        this._storeDemo(demo, { birds: mine, kin: now?.kin || [], settings: now?.settings || {}, joined: now?.joined, formerly: now?.formerly });
    },

    /** デモの家系の記録。家系ごとに、曾祖父母・祖父母・父母・子 */
    _generateDemoBirds() {
        const birds = [];
        // ============================================================
        // ヘルパー: 個体生成関数
        // ============================================================
        // 個体に書くのは、番号・名前・性別・遺伝子型か羽色・父と母だけ。世代は父の世代の次（生年月日とメモも、ここから）、系統は番号の頭の家系から決まる
        const generations = new Map();
        const bird = (id, name, sex, pedigree, note, more) => {
            const generation = pedigree.sire ? generations.get(pedigree.sire) + 1 : 0; generations.set(id, generation);
            const { lineage } = Object.values(this.DEMO_FAMILIES).find(f => id.startsWith(f.head));
            const full = short => this._ID.demo + short, parents = Object.fromEntries(Object.entries(pedigree).map(([side, short]) => [side, short && full(short)]));
            return { id: full(id), name, code: id.toUpperCase().replace('_', ''), sex, birthDate: `202${generation}-01-01`, lineage, pedigree: parents, notes: `Demo G${generation}${note}`, ...more };
        };
        // 記録の羽色（observed）は、initDemoData が遺伝子型から導いて入れる。デモの遺伝子型は、全部の座位が分かっている
        const createBird = (id, name, sex, genotype, pedigree = {}) => bird(id, name, sex, pedigree, '', { genotype: GenoData.sampleGenotype(genotype, []) });
        // 家系推定で推論する個体。全座位を「不明」として記録する（空の記録は、交配計算が全座位を野生型と読む）
        const createInferenceBird = (id, name, sex, observed, pedigree = {}) => bird(id, name, sex, pedigree, ' - For Inference', { observed, genotype: GenoData.sampleGenotype({}) });

        // ssot-data:begin デモ個体の記録。表記は scripts/ssot-literal-check が正本と照合する
        const george = createBird('g0_m1', 'George', 'male', {
            violet: 'vv',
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
        });

        const helen = createBird('g0_f1', 'Helen', 'female', {
            violet: 'vv',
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
        });
        const ivan = createBird('g0_m2', 'Ivan', 'male', {
            violet: 'vv',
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
        });

        const julia = createBird('g0_f2', 'Julia', 'female', {
            violet: 'vv',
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
        });
        const kevin = createBird('g0_m3', 'Kevin', 'male', {
            violet: 'vv',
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
        });

        const laura = createBird('g0_f3', 'Laura', 'female', {
            violet: 'vv',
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
        });
        const martin = createBird('g0_m4', 'Martin', 'male', {
            violet: 'vv',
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
        });

        const nancy = createBird('g0_f4', 'Nancy', 'female', {
            violet: 'Vv',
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
        });
        birds.push(george, helen, ivan, julia, kevin, laura, martin, nancy);
        const adam = createBird('g1_m1', 'Adam', 'male', {
            violet: 'vv',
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
        }, {
            sire: 'g0_m1', dam: 'g0_f1'
        });
        const beth = createBird('g1_f1', 'Beth', 'female', {
            violet: 'vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            sire: 'g0_m2', dam: 'g0_f2'
        });
        const chris = createBird('g1_m2', 'Chris', 'male', {
            violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: 'cin', ino: '+', opaline: '+' },
                Z2: { cinnamon: '+', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'aq' },
                chr2: { dark: 'd', parblue: '+' }
            }
        }, {
            sire: 'g0_m3', dam: 'g0_f3'
        });
        const diana = createBird('g1_f2', 'Diana', 'female', {
            violet: 'Vv',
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
            sire: 'g0_m4', dam: 'g0_f4'
        });
        birds.push(adam, beth, chris, diana);
        const eric = createBird('g2_m1', 'Eric', 'male', {
            violet: 'vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: '+', opaline: 'op' },
                Z2: { cinnamon: '+', ino: 'ino', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            sire: 'g1_m1', dam: 'g1_f1'
        });
        const fiona = createBird('g2_f1', 'Fiona', 'female', {
            violet: 'Vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: 'cin', ino: '+', opaline: '+' },
                Z2: null
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, {
            sire: 'g1_m2', dam: 'g1_f2'
        });
        birds.push(eric, fiona);

        const fullPedigree = {
            sire: 'g2_m1', dam: 'g2_f1'
        };
        const oscar = createBird('g3_01', 'Oscar', 'male', {
            violet: 'vv',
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
        }, fullPedigree);
        const penny = createBird('g3_02', 'Penny', 'female', {
            violet: 'vv',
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
        }, fullPedigree);
        const quinn = createBird('g3_03', 'Quinn', 'male', {
            violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: 'ino', opaline: 'op' },
                Z2: { cinnamon: 'cin', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'D', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree);
        const rose = createBird('g3_04', 'Rose', 'female', {
            violet: 'vv',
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
        }, fullPedigree);
        const sam = createBird('g3_05', 'Sam', 'male', {
            violet: 'vv',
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
        }, fullPedigree);
        const tara = createBird('g3_06', 'Tara', 'female', {
            violet: 'vv',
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
        }, fullPedigree);
        const uma = createBird('g3_07', 'Uma', 'female', {
            violet: 'Vv',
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
        }, fullPedigree);
        const victor = createBird('g3_08', 'Victor', 'male', {
            violet: 'vv',
            pied_rec: '++', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: 'ino', opaline: 'op' },
                Z2: { cinnamon: 'cin', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'aq' },
                chr2: { dark: 'd', parblue: 'aq' }
            }
        }, fullPedigree);
        const wendy = createBird('g3_09', 'Wendy', 'female', {
            violet: 'vv',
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
        }, fullPedigree);
        const xavier = createBird('g3_10', 'Xavier', 'male', {
            violet: 'vv',
            pied_rec: '+pi', pied_dom: '++', dilute: '++',
            fallow_pale: '++', fallow_bronze: '++',
            edged: '++', orangeface: '++', pale_headed: '++',
            Z_linked: {
                Z1: { cinnamon: '+', ino: 'ino', opaline: 'op' },
                Z2: { cinnamon: 'cin', ino: '+', opaline: '+' }
            },
            autosomal_1: {
                chr1: { dark: 'd', parblue: 'tq' },
                chr2: { dark: 'd', parblue: 'tq' }
            }
        }, fullPedigree);
        birds.push(oscar, penny, quinn, rose, sam, tara, uma, victor, wendy, xavier);
        // FAMILY B: FAMILY A と血のつながりが無い家系
        // Family B - G0: 曾祖父母
        const aaron = createBird('b0_m1', 'Aaron', 'male', {
            violet: 'vv',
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
        });

        const bella = createBird('b0_f1', 'Bella', 'female', {
            violet: 'vv',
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
        });
        const carl = createBird('b0_m2', 'Carl', 'male', {
            violet: 'vv',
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
        });

        const daisy = createBird('b0_f2', 'Daisy', 'female', {
            violet: 'vv',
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
        });
        const edward = createBird('b0_m3', 'Edward', 'male', {
            violet: 'vv',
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
        });

        const flora = createBird('b0_f3', 'Flora', 'female', {
            violet: 'vv',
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
        });
        const gary = createBird('b0_m4', 'Gary', 'male', {
            violet: 'vv',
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
        });

        const holly = createBird('b0_f4', 'Holly', 'female', {
            violet: 'vv',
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
        });
        birds.push(aaron, bella, carl, daisy, edward, flora, gary, holly);
        // Family B - G1: 祖父母
        const ian = createBird('b1_m1', 'Ian', 'male', {
            violet: 'vv',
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
            sire: 'b0_m1', dam: 'b0_f1'
        });
        const jane = createBird('b1_f1', 'Jane', 'female', {
            violet: 'vv',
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
            sire: 'b0_m2', dam: 'b0_f2'
        });
        const kyle = createBird('b1_m2', 'Kyle', 'male', {
            violet: 'vv',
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
            sire: 'b0_m3', dam: 'b0_f3'
        });
        const lisa = createBird('b1_f2', 'Lisa', 'female', {
            violet: 'vv',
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
            sire: 'b0_m4', dam: 'b0_f4'
        });
        birds.push(ian, jane, kyle, lisa);
        // Family B - G2: 父母
        const mike = createBird('b2_m1', 'Mike', 'male', {
            violet: 'vv',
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
            sire: 'b1_m1', dam: 'b1_f1'
        });
        const nina = createBird('b2_f1', 'Nina', 'female', {
            violet: 'vv',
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
            sire: 'b1_m2', dam: 'b1_f2'
        });
        birds.push(mike, nina);
        // Family B - G3: 子

        const fullPedigreeB = {
            sire: 'b2_m1', dam: 'b2_f1'
        };
        const andy = createBird('b3_01', 'Andy', 'male', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const bonnie = createBird('b3_02', 'Bonnie', 'female', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const cody = createBird('b3_03', 'Cody', 'male', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const dawn = createBird('b3_04', 'Dawn', 'female', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const ethan = createBird('b3_05', 'Ethan', 'male', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const grace = createBird('b3_06', 'Grace', 'female', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const henry = createBird('b3_07', 'Henry', 'male', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const iris = createBird('b3_08', 'Iris', 'female', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const jake = createBird('b3_09', 'Jake', 'male', {
            violet: 'vv',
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
        }, fullPedigreeB);
        const kate = createBird('b3_10', 'Kate', 'female', {
            violet: 'vv',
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
        }, fullPedigreeB);
        birds.push(andy, bonnie, cody, dawn, ethan, grace, henry, iris, jake, kate);
        // FAMILY C: 羽色と血統だけを記録した家系（家系図の推論を試す）
        // Family C - G0: 曾祖父母
        const leo = createInferenceBird('c0_m1', 'Leo', 'male', { baseColor: 'green' });
        const maria = createInferenceBird('c0_f1', 'Maria', 'female', { baseColor: 'lutino' });
        const nathan = createInferenceBird('c0_m2', 'Nathan', 'male', { baseColor: 'opaline_green' });
        const olive = createInferenceBird('c0_f2', 'Olive', 'female', { baseColor: 'aqua' });
        const peter = createInferenceBird('c0_m3', 'Peter', 'male', { baseColor: 'aqua_dark' });
        const rita = createInferenceBird('c0_f3', 'Rita', 'female', { baseColor: 'turquoise_dark' });
        const simon = createInferenceBird('c0_m4', 'Simon', 'male', { baseColor: 'cinnamon_green' });
        const tina = createInferenceBird('c0_f4', 'Tina', 'female', { baseColor: 'violet_aqua' });

        birds.push(leo, maria, nathan, olive, peter, rita, simon, tina);
        // Family C - G1: 祖父母
        const warren = createInferenceBird('c1_m1', 'Warren', 'male', { baseColor: 'lutino' }, {
            sire: 'c0_m1', dam: 'c0_f1'
        });
        const yolanda = createInferenceBird('c1_f1', 'Yolanda', 'female', { baseColor: 'opaline_seagreen' }, {
            sire: 'c0_m2', dam: 'c0_f2'
        });
        const zeke = createInferenceBird('c1_m2', 'Zeke', 'male', { baseColor: 'seagreen_dark' }, {
            sire: 'c0_m3', dam: 'c0_f3'
        });
        const abby = createInferenceBird('c1_f2', 'Abby', 'female', { baseColor: 'cinnamon_aqua' }, {
            sire: 'c0_m4', dam: 'c0_f4'
        });

        birds.push(warren, yolanda, zeke, abby);
        // Family C - G2: 父母
        const blake = createInferenceBird('c2_m1', 'Blake', 'male', { baseColor: 'green' }, {
            sire: 'c1_m1', dam: 'c1_f1'
        });
        const carmen = createInferenceBird('c2_f1', 'Carmen', 'female', { baseColor: 'seagreen_dark' }, {
            sire: 'c1_m2', dam: 'c1_f2'
        });

        birds.push(blake, carmen);
        // Family C - G3: 子

        const fullPedigreeC = {
            sire: 'c2_m1', dam: 'c2_f1'
        };
        const derek = createInferenceBird('c3_01', 'Derek', 'male', { baseColor: 'darkgreen' }, fullPedigreeC);
        const ellie = createInferenceBird('c3_02', 'Ellie', 'female', { baseColor: 'lutino' }, fullPedigreeC);
        const felix = createInferenceBird('c3_03', 'Felix', 'male', { baseColor: 'seagreen_dark' }, fullPedigreeC);
        const gia = createInferenceBird('c3_04', 'Gia', 'female', { baseColor: 'opaline_seagreen_dark' }, fullPedigreeC);
        const harvey_c = createInferenceBird('c3_05', 'Harvey', 'male', { baseColor: 'turquoise' }, fullPedigreeC);
        const ivy_c = createInferenceBird('c3_06', 'Ivy', 'female', { baseColor: 'creamino_seagreen' }, fullPedigreeC);
        const jordan = createInferenceBird('c3_07', 'Jordan', 'male', { baseColor: 'green' }, fullPedigreeC);
        const kira = createInferenceBird('c3_08', 'Kira', 'female', { baseColor: 'opaline_turquoise' }, fullPedigreeC);
        const liam = createInferenceBird('c3_09', 'Liam', 'male', { baseColor: 'seagreen' }, fullPedigreeC);
        const nadia = createInferenceBird('c3_10', 'Nadia', 'female', { baseColor: 'pure_white' }, fullPedigreeC);

        birds.push(derek, ellie, felix, gia, harvey_c, ivy_c, jordan, kira, liam, nadia);
        // ssot-data:end

        return birds;
    },

    /** デモの家系: 記号 → 作ったときの系統の欄と、名前（辞書の鍵）。先頭が、最初に開くもの。系統の欄は利用者が直せるので、個体は、作ったときの番号の一覧（settings.demo.families）で見分ける */
    DEMO_FAMILIES: { C: { head: 'c', lineage: 'Demo C', name: 'demo_family_empty_c' }, A: { head: 'g', lineage: 'Demo A', name: 'demo_family_known' }, B: { head: 'b', lineage: 'Demo B', name: 'demo_family_known' } },

    /** デモの家系の家系図。起点は、その家系で、親が居て子が居ない個体。兄弟は、ほかの家系図と同じ規則（autoPopulatePedigree）で並ぶ */
    demoFamily(family) {
        const ids = this.load()?.settings?.demo?.families?.[this.DEMO_FAMILIES[family]?.lineage] || [], start = this.getAllBirds().find(b => ids.includes(b.id) && b.pedigree.sire && !this.getOffspring(b.id).length);
        return start ? this.autoPopulatePedigree(start.id) : null;
    },

    /** 記録の版（最後に変わった時刻）。記録が無い・時刻が無いときは '' */
    versionOf: record => record?.updatedAt || '',

    /** 家系図に置く個体の、記録の欄（書いていない欄も、空で持つ）。羽色は、登録の記録と同じく observed（表）と phenotype（独自の名前） */
    placed: ({ name = '', code = '', sex = GenoData.unsaid(), observed, phenotype = '', genotype, inbreedingGen = 0, pedigree }) => ({ name, code, sex, observed: observed || {}, phenotype, genotype: genotype || {}, inbreedingGen, pedigree: pedigree || {} }),

    /** 登録の記録 → 家系図に置く個体。登録の個体と、登録から消した個体は番号（dbId）で置く。手で書いた祖先は、手で置いた個体と同じ形で、記録の番号（id）だけを持つ（recordAt が、その番号の記録を引く） */
    mapBird(record, place) {
        return this.seated({ id: record.id, ...(record.written ? {} : { dbId: record.id, dbUpdated: this.versionOf(record) }), ...this.placed(record) }, place);
    },
    /** 家系図の位置に置いた個体。性別の分からない個体は、その位置の性別で読む（父の欄に居るならオス。_sexOf と同じ考え方） */
    seated(b, place) { const sex = place ? GenoData.sexAt(place) : ''; return sex && !GenoData.isSexed(b.sex) ? { ...b, sex } : b; },

    /**
     * 個体の親の記録をたどって、家族（位置 → 個体）を作る
     * @param {string} birdId - 起点となる個体ID（子または親）
     * @returns {Object} 位置（GenoData.ancestors）と子の並び → 置く個体
     */
    autoPopulatePedigree(birdId) {
        const toBirdData = (id, place) => { const bird = this.recordOf(id); return bird ? this.mapBird(bird, place) : null; };   // 登録していない祖先も置く

        const startBird = this.getBird(birdId);
        if (!startBird) {
            console.warn(`[BirdDB] Bird not found: ${birdId}`);
            return null;
        }

        // 祖先の位置ごとの番号: 本人の血統欄（_lineOf が、父母をたどったもの）
        const at = startBird.pedigree || {};

        // 兄弟姉妹（同じ親を持つ個体）を自動検索
        const offspringIds = at.sire && at.dam ? this.childrenOf(at.sire, at.dam).map(b => b.id) : [birdId];

        const familyName = startBird.lineage || startBird.name || '';

        return this.familyOf({
            name: familyName,
            ...Object.fromEntries(GenoData.ancestors().map(pos => [pos, toBirdData(at[pos], pos)])),
            offspring: offspringIds.map(id => toBirdData(id)).filter(b => b !== null),   // 子（兄弟姉妹）
        });
    },

    /** 祖先の位置の名前（家系図の欄・血統欄の知らせ） */
    positionName(position) {
        return ANCESTOR_NAMES[position]?.full || position;
    },

    /** 家系図1枚の形: 名前・保存した日時・祖先の位置（GenoData.ancestors）・子。from にある値を入れ、無い位置は空 */
    familyOf(from = {}) {
        return { name: from.name || '', savedAt: from.savedAt || null, ...Object.fromEntries(GenoData.ancestors().map(p => [p, from[p] || null])), offspring: from.offspring || [] };
    },

    createEmptyPedigree() {
        return Object.fromEntries(GenoData.ancestors().map(pos => [pos, null]));
    },

    // ── 祖先の持ち方 ── どの鳥も、1羽に1つの記録。登録した個体は birds、登録していない祖先は kin にあり、どちらも親は sire・dam の番号だけを持つ。
    // kin は3種類: 手で書いた祖先（written。番号は、作ったときに付ける kin_…）・登録から消した個体や、番号だけ分かる個体・名前の分からない中間の祖先（blank）。
    // 祖父母より上は、読むたびに父母をたどって求める（_lineOf）。祖先を書く入口は _write だけ、2つの記録を1羽にまとめる入口は _join だけ

    /** 登録していない祖先の記録として読めるか */
    _isKin(k) { return !!k && typeof k === 'object' && typeof k.id === 'string' && !!k.id; },

    /** 記録の引き出し: 番号 → 1羽の記録。登録の番号と kin の番号が同じなら、登録のほう */
    _index(data) {
        if (!data.kin) data.kin = [];
        const { kin } = data, birds = new Set(data.birds.map(b => b.id)), all = () => [...kin, ...data.birds].map(b => [b.id, b]), byId = new Map(all());
        const key = this._nameAt;
        let names = null;   // 手で書いた祖先の、性別と名前（コード）→ 記録の一覧
        const learn = k => { if (k.written) this._callings(k).forEach(v => { const at = key(k.sex, v); names.set(at, [...(names.get(at) || []), k]); }); };
        const called = (sex, text) => { if (!names) { names = new Map(); kin.forEach(learn); } return names.get(key(sex, text)) || []; };   // 書いた順
        return {
            data, get: id => byId.get(id) || null, isBird: id => birds.has(id), all: () => byId.values(),
            called,
            add: said => { const k = this._kinShape(said); kin.push(k); byId.set(k.id, k); if (names) learn(k); return k; },
            relearn: () => { names = null; },   // 記録の名前・コードを替えた
            drop: k => { const i = kin.indexOf(k); if (i >= 0) kin.splice(i, 1); if (byId.get(k.id) === k) byId.delete(k.id); names = null; },
            reset: list => { kin.splice(0, kin.length, ...list); byId.clear(); all().forEach(([id, b]) => byId.set(id, b)); names = null; }   // kin の一覧を list に戻す
        };
    },

    /** 記録の呼び名: 名前・コード・「名前 (コード)」 */
    _callings({ name, code }) { return [name, code, name && code ? birdTag({ name, code }) : ''].filter(v => !this.isUnknownName(v)); },

    /** 2つの性別が、同じ1羽のものでありうるか（どちらかが分からなければ、ありうる） */
    _sexMay(a, b) { return !GenoData.isSexed(a) || !GenoData.isSexed(b) || a === b; },
    /** 個体の記録が、その性別のものでありうるか。性別が分からないと書いてあれば、遺伝子型で見る（GenoData.sexesOf） */
    _fits(bird, sex) { return this._sexMay(bird?.sex, sex) && (GenoData.isSexed(bird?.sex) || !GenoData.isSexed(sex) || GenoData.sexesOf(bird?.genotype).includes(sex)); },
    /** 画面から届いた性別のうち、記録に書くもの。画面が出す性別は、親の欄から読んだもののことがある（_sexOf）: 触っていなければ、was に書いてあるままにする（読んだ性別を、確かめた性別にしない） */
    _sexSaid(sex, was, ix) { return sex === this._sexOf(was, ix) ? was.sex : sex; },
    /** 登録に居る、同じ鳥でありうる個体（コードが同じか、名前が同じで性別が食い違わない）。無ければ undefined */
    twinOf({ id, name, code, sex }) { return this.getAllBirds().find(b => b.id !== id && (this._calls(name, b) && this._sexMay(b.sex, sex) || this._calls(code, { name: b.code }))); },

    /** 2つの記録の、名前とコードが同じか（大文字・全角の違いは見ない） */
    sameName: (a, b) => ['name', 'code'].every(k => nameKey(a[k]) === nameKey(b[k])),
    /** 書いた文字が、この個体の呼び名のどれかか */
    _calls(text, bird) { return this._callings(bird).some(v => nameKey(v) === nameKey(text)); },

    /** 番号 id の記録。手で書いた祖先は、書いた欄（side）の性別のものだけ。無ければ null */
    _byNumber(ix, id, side) { const hit = ix.get(id); return hit && !(hit.written && hit.sex !== GenoData.sexAt(side || 'sire')) ? hit : null; },

    /** 番号の形の文字か（記録が無くても、名前ではなく、登録に無い個体の番号として読む） */
    _numbered(text) { return Object.values(this._ID).some(head => String(text).startsWith(head)); },
    /**
     * 書かれた祖先 said（番号・文字・{ id, name, code }）の読み方（ここだけ）: { id, name, code }。id は、その番号の記録があるか、番号の形か、名前・コードと一緒に書いてあるときだけ。
     * id が無ければ、文字だけで書いた祖先（どの鳥かは、文字からは決めない。答え picks が決める）
     */
    _said(ix, said) {
        let { id = null, name = '', code = '' } = typeof said === 'object' ? said : { id: said };
        if (id && !ix.get(id) && !name && !code && !this._numbered(id)) { name = id; id = null; }
        if (code && this.isUnknownName(name)) name = '';   // 名前は分からないが、コードは分かる
        return { id: id || null, name: name || '', code: code || '' };
    },
    /** 番号で書かれた祖先の記録。その番号の記録が無ければ、1羽の記録を kin に作る（もうある番号の記録は、置き換えない: 手で書いた祖先の番号を、性別の違う欄に書いたら、別の1羽） */
    _who(ix, said, side, mint = () => this._kinId()) {
        const { id, name, code } = this._said(ix, said), other = ix.get(id), sex = GenoData.sexAt(side || 'sire');
        return this._byNumber(ix, id, side) || ix.get(other && mint()) || ix.add(other ? { id: mint(), name: other.name, code: other.code, sex, written: true } : { id, name, code, sex });   // other: 性別の違う欄に書いた、手で書いた祖先の番号。同じ名前の、その性別の別の1羽（同じ番号を同じ性別の欄に書いた所は、同じ1羽）
    },
    /** 文字だけで書いた祖先 { name, code }（性別 sex の欄）と同じ鳥かを聞く相手（聞く相手を挙げる決まりは、ここだけ。決めるのは答え）: もうある手で書いた祖先のうち、その名前・コードで呼べるもの。両方にコードがあって違えば、別の鳥なので挙げない */
    _namesakes(ix, sex, { name, code }) {
        return [...new Set(this._callings({ name, code }).flatMap(v => ix.called(sex, v)))].filter(k => this.alike({ name, code }, k));
    },
    /**
     * 取り込むファイルの、文字だけで書いた祖先（番号が無い）の一覧 [{ i, k, sex, text, hands }]。says: _write に渡す書き手の一覧。text は、書いた名前（コードがあれば「名前 (コード)」）。
     * hands: もうある手で書いた祖先のうち、その文字で呼べるもの（同じ性別）
     */
    _loneIn(ix, says) {
        const all = says.flatMap(({ line }, i) => Object.entries(line).flatMap(([k, v]) => {
            const said = v ? this._said(ix, v) : null, sex = GenoData.sexAt(k), text = (said && !said.id && birdTag(said)) || '';
            return text && !this.isUnknownName(said.name || said.code) ? [{ i, k, sex, text, hands: this._namesakes(ix, sex, said) }] : [];
        })), groups = new Map(), at = n => n.i + ' ' + this._nameAt(n.sex, n.text), called = new Map();
        // 同じ文字の欄は、どの書き方でも、同じ相手（どれかの書き方で呼べる祖先の全部）: 「同じ文字は同じ1羽」「もうある祖先と同じ鳥」の答えが、書き方で割れない
        all.forEach(n => { const key = this._nameAt(n.sex, n.text); called.set(key, [...new Set([...(called.get(key) || []), ...n.hands])]); });
        all.forEach(n => { n.hands = called.get(this._nameAt(n.sex, n.text)); });
        // 1つの記録の血統で、同じ文字が真上・真下に並ぶ: 上の欄は、聞く相手にしない（答えが無いので、いつも新しい1羽）
        all.forEach(n => groups.set(at(n), [...(groups.get(at(n)) || []), n]));
        const may = new Set([...groups.values()].flatMap(g => this._askable(g, n => n.k)));
        return all.filter(n => may.has(n));
    },
    /**
     * 同じ文字を書いた欄 places のうち、同じ鳥かを聞ける欄（真上・真下の欄の同じ名前の決まりは、ここだけ。登録画面も取り込みも、ここを通す）。
     * 真上・真下に並ぶ欄（親子の位置）の鳥は、同じ鳥ではありえない。下（子に近い方）の欄だけを聞き、上の欄は、聞かずに別の鳥
     */
    _askable(places, fieldOf) { return places.filter(n => !places.some(m => GenoData.isAbove(fieldOf(n), fieldOf(m)))); },
    /**
     * 取り込むファイルの文字だけで書いた祖先のうち、もうある手で書いた祖先と同じ鳥かを聞けるもの [{ …_loneIn の行, at }]: その文字で呼べる祖先がちょうど1羽で、その祖先を呼べる文字も、ファイルにその1つだけ。
     * 1羽の祖先を呼べる文字が2つ以上（「P」の祖先に「P (R1)」と「P (R2)」）なら、どれがその鳥かは決まらないので、聞かない（どれも新しい鳥）
     */
    _handTies(ix, says) {
        const one = this._loneIn(ix, says).filter(n => n.hands.length === 1).map(n => ({ ...n, at: this._nameAt(n.sex, n.text) })), texts = new Map();
        one.forEach(n => texts.set(n.hands[0].id, (texts.get(n.hands[0].id) || new Set()).add(n.at)));
        return one.filter(n => texts.get(n.hands[0].id).size === 1);
    },
    /** 取り込むファイルの文字だけで書いた祖先のうち、同じ鳥かを聞くもの { file: ファイルの中で、同じ性別の欄に2か所以上書いた同じ文字, hands: もうある手で書いた祖先と同じ名前の文字 }（どちらも、書いた文字の一覧）。答え names が無いうちは、file に挙げる文字が hands にも当たるなら、file だけを聞く。答えたあとに、まだ聞いていない hands を返す */
    _namesAsk(ix, says, names = null) {
        const { lone, times, at } = this._loneTimes(ix, says), texts = list => [...new Map(list.map(n => [at(n), n.text])).values()], ties = this._handTies(ix, says), twice = n => times.get(at(n)) > 1;
        if (!names) return { file: texts(lone.filter(twice)), hands: texts(ties.some(twice) ? [] : ties) };
        return { file: [], hands: texts(names.hands === undefined && !names.tied ? this._namesTies(ix, says, names) : []) };
    },
    /** 文字だけで書いた祖先の欄と、同じ性別・同じ文字の欄がファイルにいくつあるか */
    _loneTimes(ix, says) {
        const lone = this._loneIn(ix, says), at = n => this._nameAt(n.sex, n.text), times = new Map();
        lone.forEach(n => times.set(at(n), (times.get(at(n)) || 0) + 1));
        return { lone, times, at };
    },
    /** もうある手で書いた祖先と同じ鳥かを、聞ける・つなげる欄。ファイルに2か所以上ある文字は、ファイルの中で同じ1羽と答えたときだけ（別の鳥なら、どちらがその祖先かは決まらない） */
    _namesTies(ix, says, names) {
        const { times } = this._loneTimes(ix, says);
        return this._handTies(ix, says).filter(n => names.file || times.get(n.at) === 1);
    },
    /**
     * 取り込むファイルの文字だけで書いた祖先に、利用者の答え names を、_write の答え（picks）にして付ける。答えが無ければ、同じ文字でも1か所ずつ別の鳥。
     * names.tied（性別と文字 → 番号）: もうある手で書いた祖先と同じ鳥と答えた文字と、その祖先。聞いたとき（何も足す前）の相手で、続きの取り込みでも数え直さない（足したばかりの同じ名前の祖先を、聞いていないのにつながない）
     * names.file: ファイルの中の、同じ性別の欄の同じ文字は、同じ1羽。names.made（印 → 前に作った記録の番号）は、同じファイルの続きの取り込みで、同じ1羽にするための控え
     */
    _namePicks(ix, says, names = {}) {
        says.forEach(x => { x.picks = {}; });
        this._loneIn(ix, says).forEach(({ i, k, sex, text, hands }) => {
            const at = this._nameAt(sex, text), token = this.PICK_NEW + at, made = names.file ? ix.get(names.made?.[token]) : null, tied = ix.get(names.tied?.[at]);
            if (tied?.written && hands.includes(tied)) says[i].picks[k] = tied.id;
            else if (names.file) says[i].picks[k] = made?.written ? made.id : token;
        });
        return says;
    },
    /** 登録していない祖先の、新しい番号 */
    _kinId() { return this._ID.kin + Date.now().toString(36) + Math.random().toString(36).slice(2, 10); },
    /** 手で書いた祖先を、性別と名前で引くときの鍵 */
    _nameAt: (sex, name) => GenoData.sexMark(sex) + nameKey(name),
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
    _lineOf(bird, ix) { return Object.fromEntries(Object.entries(this._placesOf(ix, bird)).map(([k, id]) => [k, id && !ix.get(id).blank ? id : null])); },
    /** 位置 → 番号。名前の分からない祖先も入れる（bird は、記録か番号） */
    _placesOf(ix, bird) {
        const at = {}, from = typeof bird === 'string' ? ix.get(bird) : bird;
        return Object.fromEntries(Object.keys(this.createEmptyPedigree()).map(k => {
            const [below, side] = GenoData.placeStep(k), child = below ? at[below] : from;
            at[k] = child ? ix.get(child[side]) : null;
            return [k, at[k] ? at[k].id : null];
        }));
    },

    /** 血統欄の形で書かれた祖先を、個体から取り出す。個体に残るのは、父と母の番号の欄だけ（空にして返すので、_write で入れる） */
    _takeLine(b) {
        const p = b.pedigree && typeof b.pedigree === 'object' ? b.pedigree : {}, line = Object.fromEntries(Object.keys(this.createEmptyPedigree()).map(k => [k, p[k] || null]));
        GenoData.parents().forEach(side => {
            const ref = b[side] && typeof b[side] === 'object' ? b[side] : { id: b[side] }, id = line[side] || ref.id || null;
            line[side] = (ref.id || null) === id ? { id, name: ref.name || '', code: ref.code || '' } : id;
            b[side] = null;
        });
        delete b.pedigree;
        return line;
    },

    /**
     * 血統欄の形で書かれた祖先を、1羽ずつの記録に入れる（祖先を書く、ただ1つの入口）。says: [{ bird, line, shown, own, over, apart, force, picks }]
     *   picks: 文字だけで書いた祖先（番号が無い）が、どの鳥かの答え（位置 → もうある記録の番号 / 「+印」= 同じ印の欄と同じ、新しい1羽）。答えの無い文字は、同じ文字の記録があっても、いつも新しい1羽（文字から同じ鳥を推測しない）
     *   own: bird 自身の記録として書く（父と母は、書いたとおりになる）。shown: 書いた人に見えていた値。見えていた値を直した・消したときだけ、もうある記録を替える
     *   force: 画面を開いたあとに別の窓で直された記録も、画面で直した欄は、その値に替える（上書きしてよいと答えたとき）
     *   over: 見えていなくても、書いてある値に替えてよい個体の番号（ファイルの内容に置き換えると答えたとき）。それ以外の個体の祖先でもある記録は替えない
     * 見えていた、手で書いた祖先の文字を、どこにも無い文字に直した: 同じ1羽の名前の直しなので、その記録の名前を替える（その先の祖先も、ほかの子孫とのつながりも残る）。別の鳥だと答えたとき（apart）は、別の記録を作る
     * 登録済みの個体の親は、その個体の記録が正本なので、ほかの個体の欄からは替えない（手で書いた祖先だけは直せる）。空いていれば入れる。
     * 1度に書く記録どうしが食い違う親は、どちらが正しいか分からないので入れない。食い違い（refused に、[子, 側] → 理由）が分かったら、書く前に戻して、その親を入れずに初めから書く（途中まで入れたものを1つずつ外すと、まとめた祖先が、別の個体に付いて残る）
     * @return {{ loops: Array, unused: Array, renamed: Array, named: Array }} 輪になるので外した親 { bird, field, id }・使わなかった祖先 { bird, field, id, kept }・名前を直した祖先 { field, was, name, id, places: 同じ祖先が出ていて直していない位置 }・文字だけで書いて、新しい1羽にした祖先 { bird, field, text, sex, id }
     */
    _write(ix, says) {
        const was = [...ix.all()].map(b => [b, { ...b }]), kin = [...ix.data.kin], { joined, formerly } = JSON.parse(JSON.stringify(ix.data)), refused = new Map(), blanks = new Map();
        for (;;) {
            const out = this._writeOnce(ix, says, refused, blanks);
            if (out) { this._sameSplit(ix); return out; }
            was.forEach(([b, own]) => { Object.keys(b).forEach(k => { delete b[k]; }); Object.assign(b, own); });
            Object.entries({ joined, formerly }).forEach(([k, v]) => { if (v) ix.data[k] = JSON.parse(JSON.stringify(v)); else delete ix.data[k]; });
            ix.reset(kin);
        }
    },
    /** 「名前 (コード)」の形の名前だけを持つ手書きの祖先は、同じ呼び方の、コードを分けて持つ手書きの祖先（同じ性別）が居れば、同じ分け方で持つ（別の鳥でも。あとで名前だけ・コードだけを書いたときに、聞く相手から漏れない）。書いた順・読んだ順によらない: 分け方は、文字の順で先のもの */
    _sameSplit(ix) {
        const hands = [...ix.all()].filter(k => k.written), split = new Map(), order = k => JSON.stringify([k.name, k.code]);
        hands.filter(k => k.code).forEach(k => { const at = this._nameAt(k.sex, birdTag(k)); if (!split.has(at) || order(k) < order(split.get(at))) split.set(at, k); });
        const loose = hands.filter(k => !k.code && split.has(this._nameAt(k.sex, k.name)));
        loose.forEach(k => { const { name, code } = split.get(this._nameAt(k.sex, k.name)); Object.assign(k, { name, code }); });
        if (loose.length) ix.relearn();
    },
    /** _write の1回分。refused に無い食い違いが見つかったら、refused に足して null を返す。blanks: 名前の分からない祖先に付けた番号 [書いた記録, 位置] → 番号（書き直しても、同じ番号にする） */
    _writeOnce(ix, says, refused, blanks) {
        const loops = [], unused = [], renamed = [], named = [], sawAt = says.map(() => ({})), fields = Object.keys(this.createEmptyPedigree()), at = says.map(() => ({})),
            became = new Map(), placed = new Map([...refused].map(([key]) => [key, { next: null, mine: false, heard: [], before: null }])), keyOf = (child, side) => JSON.stringify([child.id, side]);   // 名前の分からなかった祖先の記録 → 誰か分かって、まとめた先。この回に書いた親 [子, 側] → { next（食い違うので入れないなら null）, mine, heard, before }
        let again = false;
        const refuseAt = (key, why) => { again = again || !refused.has(key); refused.set(key, why); };
        const refuse = (list, kept) => list.forEach(({ i, k, bird, next }) => { unused.push({ bird, field: k, id: next.id, kept }); at[i][k] = null; });   // 書いた祖先を使わない。その先に書いてある祖先も、この道からは入れない
        const changed = (i, k) => { const { line, shown } = says[i], was = shown?.[k]; return !!was && !is(line[k], was); };   // 書いた人に見えていて、直した・消した祖先
        const whose = b => { while (became.has(b)) b = became.get(b); return b; };   // 親を書く相手と、書く親。誰か分かってまとめた記録なら、その先
        // 名前の分からない祖先 from が、next だと分かった: from に書いてあった親は、この回に next へ書いた親と同じに比べる。どちらも同じ回に書いたものなら、どちらも入れない（読む順番で、答えを変えない）。
        // 登録にあった親は、そちらが正しい。c は、誰か分かった位置を書いた人
        const merge = (from, next, c) => {
            if (from === next) return;
            if (this._leads(ix, from.id, next.id) || this._leads(ix, next.id, from.id)) { parted.push({ from, c }); return; }   // どちらかが、もう一方の祖先: 同じ1羽ではない。from を親に持つ、ほかの個体のために残す
            became.set(from, next);
            GenoData.parents().forEach(side => {
                const keys = [from, next].map(b => keyOf(b, side)), [a, b] = [from, next].map(x => ix.get(x[side])), [mineOf, had] = keys.map(key => placed.get(key)), field = fields.includes(GenoData.upPlace(c.k, side)) ? GenoData.upPlace(c.k, side) : c.k;
                const drop = (put, kept, id) => (put?.heard.length ? refuse(put.heard, kept) : id && unused.push({ bird: c.bird, field, id, kept }));
                if (!a && !mineOf) return;
                placed.delete(keys[0]); from[side] = null;
                if (a && !a.blank && this._leads(ix, a.id, next.id)) { loops.push(...(mineOf?.heard || []).map(h => ({ bird: h.bird, field: h.k, id: h.next.id })), ...(mineOf ? [] : namedAbove(a)).map(b => ({ bird: c.bird, field, id: b.id }))); return; }
                const stop = () => { [mineOf, had].forEach(put => put && drop(put, null)); refuseAt(keys[1], 'differ'); };
                if (mineOf && !mineOf.next) { if (!had || had.mine) { if (!b || b.blank) placed.set(keys[1], mineOf); } else stop(); return; }   // from の側で、もう食い違っていた
                if (a.blank) { if (b) merge(a, b, { ...c, k: field }); else next[side] = a.id; return; }
                if (had && !had.next) { drop(mineOf, null, a.id); return; }
                if (!b || b.blank) {
                    next[side] = a.id;
                    if (mineOf) placed.set(keys[1], mineOf);
                    if (b) merge(b, a, { ...c, k: field });
                    return;
                }
                if (a === b || this._callings(a).some(v => this._calls(v, b))) { if (mineOf && had) had.heard.push(...mineOf.heard); return; }
                if (!had || had.mine || had.before === b.id) drop(mineOf, b.id, a.id);
                else if (mineOf) stop();
                else { drop(had, a.id); next[side] = a.id; placed.set(keys[1], { next: a, mine: false, heard: [], before: a.id }); }
            });
            this._join(ix, from, next);
        };
        const namedAbove = b => (!b ? [] : b.blank ? GenoData.parents().flatMap(side => namedAbove(ix.get(b[side]))) : [b]);   // 名前の分からない祖先なら、その先の、名前の分かる祖先
        const parted = [];   // まとめられず、別の1羽のまま残した、名前の分からない祖先
        const idOf = v => { const text = v && typeof v === 'object' ? v.id || (!this.isUnknownName(v.name) && v.name) || v.code : v; return text && (ix.get(text) || !this.isUnknownName(text)) ? text : null; };   // 「不明」は空欄と同じ（その番号の個体が居れば、番号）
        // 書いた値 v が、記録 id のことか: その番号か、手で書いた祖先の名前（「名前 (コード)」）そのままの文字。番号は、書いた文字ではないので、出ていた値と同じかは、これで比べる
        const former = new Map(), read = v => idOf(v);   // former: いま名前を直した祖先の、番号 → 前の名前（その祖先が出ていた欄に残っている前の名前は、直していない値。ほかの欄に新しく書いた同じ文字は、その鳥と決めない）
        const is = (v, id) => { const b = id && ix.get(id), text = read(v); return text === (id || null) || (!!text && !!b && !!b.written && !ix.get(text) && (text === b.name || text === birdTag(b) || !!former.get(id)?.includes(text))); };
        const blankId = (i, k, kind = '') => { const at = JSON.stringify([i, k, kind]); if (!blanks.has(at)) blanks.set(at, this._kinId()); return blanks.get(at); };   // kind: その位置に新しく書いた、名前のある祖先の番号は別に持つ
        // 文字だけで書いた祖先: 答え（picks）が、もうある記録の番号なら、その記録（性別の合うもの）。「+印」なら、同じ印の欄と同じ、新しい1羽。答えが無ければ、新しい1羽（どの書き手でも、文字から同じ鳥と決めない）
        const lone = said => !this._said(ix, said).id, token = pick => typeof pick === 'string' && pick.startsWith(this.PICK_NEW) && pick.length > 1;
        const picked = (i, k) => { const pick = says[i].picks?.[k], hit = pick && pick !== this.PICK_APART && !token(pick) ? ix.get(this._heir(ix.data.joined, pick, id => !!ix.get(id))) : null; return hit && !hit.blank && this._fits(hit, GenoData.sexAt(k)) ? hit : null; };
        const chosen = (i, k, said) => {
            const hit = picked(i, k), pick = says[i].picks?.[k], sex = GenoData.sexAt(k), { name, code } = this._said(ix, said);
            if (hit) { if (hit.written && !hit.code && code && nameKey(hit.name) === nameKey(name)) { hit.code = code; ix.relearn(); } else if (hit.written && !hit.code && code && name && nameKey(hit.name) === nameKey(birdTag({ name, code }))) { Object.assign(hit, { name, code }); ix.relearn(); } return hit; }   // 同じ鳥と答えた祖先の、コードが分かった
            const id = token(pick) ? blankId('', pick, 'named') : blankId(i, k, 'named'), made = ix.get(id) || ix.add({ id, name, code, sex, written: true }), rank = x => JSON.stringify([!x.code, x.name, x.code]);
            if (rank({ name, code }) < rank(made)) { Object.assign(made, { name, code }); ix.relearn(); }   // 同じ1羽にした文字の、記録に残る書き方は、読む順番で変わらない（コードを分けて書いたもの、文字の順で先のもの）
            named.push({ bird: says[i].bird, field: k, text: birdTag({ name, code }), sex, id, pick });
            return made;
        };
        for (const depth of new Set(fields.map(k => GenoData.placeDepth(k)))) {   // 祖先の位置は、近い世代から並んでいる（ancestorPlaces）
            const claims = new Map(), gaps = [], met = [];
            says.forEach(({ bird, line, shown, own, over, apart, force }, i) => fields.filter(k => GenoData.placeDepth(k) === depth).forEach(k => {
                const [below, side] = GenoData.placeStep(k), child = below ? whose(at[i][below]) : bird;
                if (!child) return;
                const now = ix.get(child[side]), real = now && !now.blank ? now : null, text = read(line[k], GenoData.sexAt(k)), said = !text ? null : text === idOf(line[k]) ? line[k] : text,
                    saw = !!shown && (!below || (sawAt[i][below] && (child.blank ? !shown[below] : shown[below] === child.id))),   // 画面に出ていた値は、たどった道筋の子がどれも、出ていたときと同じときだけ比べる（父を選び直したら、前の父の祖先とは比べない）
                    was = (sawAt[i][k] = saw) ? shown[k] || null : undefined, mine = !!own && child === bird;
                if (saw && !mine && is(line[k], was) && (text || real)) { at[i][k] = !text || real?.id === was ? now : null; return; }   // 出ていただけで、直していない: 書いたことにしない（別の窓や、もう一方の位置で直した記録を、元に戻さない）
                const seen = !!real && saw && (was === real.id || !!force) && (mine || !ix.isBird(child.id) || !!real.written);   // 見えていて、ここで直せる値
                const other = said && ix.get(text), same = said && real && (is(said, real.id) || ((!other || other.written) && this._calls(text, real)));
                if (other?.blank && real) { met.push([other, real, { bird, k }]); at[i][k] = real; return; }   // 書いた記録では名前が分からないが、こちらでは分かっている
                if (!said || same) {
                    if (!said && real && (mine || seen)) { child[side] = null; at[i][k] = null; }
                    else at[i][k] = now;
                    if (!at[i][k] && fields.some(x => GenoData.isAbove(x, k) && idOf(line[x]))) gaps.push({ i, k, child, side });   // 名前は分からないが、その先の祖先が書いてある
                    return;
                }
                const typed = this._said(ix, said).name;
                if (seen && real.written && !apart && lone(said) && typed && !picked(i, k) && was === real.id && fields.every(x => shown[x] !== real.id || is(line[x], real.id) || nameKey(idOf(line[x])) === nameKey(typed))) {
                    renamed.push({ field: k, was: birdTag(real), name: typed, id: real.id, places: fields.filter(x => shown[x] === real.id && is(line[x], real.id)) });
                    this._formerly(ix, real); former.set(real.id, [real.name, birdTag(real)]);
                    Object.assign(real, { name: typed, code: '' }); ix.relearn();   // 番号は同じ: 子孫とのつながりも、家系図に置いた欄も、そのまま付いてくる
                    at[i][k] = real;
                    return;
                }
                if (real && !mine && !seen && !(placed.has(keyOf(child, side)) && !placed.get(keyOf(child, side)).mine) && !(over && (!ix.isBird(child.id) || real.written) && this._below(ix, child.id).every(id => over.has(id)))) { if (!is(line[k], was)) unused.push({ bird, field: k, id: text, kept: real.id }); return; }
                const key = keyOf(child, side);
                claims.set(key, [...(claims.get(key) || []), { i, k, bird, child, side, mine, next: lone(said) ? chosen(i, k, said) : this._who(ix, said, side, () => blankId('', text, 'sex:' + GenoData.sexAt(k))) }]);
            }));
            claims.forEach(list => {
                list.forEach(c => { c.child = whose(c.child); c.next = whose(c.next); });
                const heard = list.some(c => c.mine) ? list.filter(c => c.mine) : list, [{ child, side, mine, next }] = heard, key = keyOf(child, side), had = placed.get(key), other = !!had && whose(had.next) !== next, asLoop = () => heard.forEach(c => loops.push({ bird: c.bird, field: c.k, id: next.id }));
                if (refused.get(key) === 'loop') { asLoop(); return; }
                if (had?.mine && other) { refuse(heard, had.next.id); return; }
                if (heard.some(c => c.next !== next) || (!mine && other)) {   // 近い世代の欄で書いたあとに、遠い世代の欄で食い違うこともある
                    refuse([...(had?.heard || []), ...heard], null);
                    if (had?.next) refuseAt(key, 'differ'); else placed.set(key, { next: null, mine: false, heard: [], before: null });
                    return;
                }
                if (!mine && this._leads(ix, next.id, child.id)) { asLoop(); return; }
                const now = ix.get(child[side]);
                if (had?.next) had.heard.push(...heard); else placed.set(key, { next, mine, heard, before: now && !now.blank ? now.id : null });
                child[side] = next.id;
                if (now?.blank) {   // 分からなかった祖先が誰か分かった: その先の祖先を引き継ぐ。ただし、書いた人が見えていて直した・消したものは、引き継がない
                    list.forEach(c => fields.filter(x => GenoData.isAbove(x, c.k) && changed(c.i, x)).forEach(x => {
                        let up = now; const steps = GenoData.placeSteps(x).slice(GenoData.placeDepth(c.k)), side = steps.pop();
                        steps.forEach(step => { up = up && ix.get(up[step]); });
                        if (up && !ix.isBird(up.id) && up[side] === says[c.i].shown[x]) up[side] = null;
                    }));
                    // もう入っている同じ1羽なら、引き継ぐものは無い（以前は自分の先に自分が居る輪と見て、消して控えで戻しただけで「輪になる」と言った）
                    if (now !== next && this._leads(ix, now.id, next.id)) { refuseAt(key, 'loop'); return; }   // 登録に、この親の先の祖先として書いてある1羽は、親にはならない
                    if (now !== next) merge(now, next, list[0]);
                }
                list.forEach(c => { at[c.i][c.k] = c.next === next ? next : null; });
            });
            met.forEach(([blank, real, c]) => { if (ix.get(blank.id) === blank) merge(blank, whose(real), c); });
            gaps.forEach(({ i, k, child: was, side }) => { const child = whose(was); at[i][k] = ix.get(child[side]) || ix.add({ id: blankId(i, k), name: '', code: '', sex: GenoData.sexAt(side), blank: true }); child[side] = at[i][k].id; });
            if (again) return null;
            // 自分の先祖が自分になる親の欄は外す。先に全部を入れてから、書いた順に見る
            if (depth === 1) says.forEach(({ bird, own }, i) => { if (own) GenoData.parents().forEach(side => { if (bird[side] && this._leads(ix, bird[side], bird.id)) { loops.push({ bird, field: side, id: bird[side] }); bird[side] = null; at[i][side] = null; } }); });
        }
        // 残した祖先が、もうだれの親でもなければ、その先に書いてあった祖先は入らない: 知らせる
        const parents = new Set([...ix.all()].flatMap(b => GenoData.parents().map(side => b[side])));
        parted.filter(({ from }) => ix.get(from.id) === from && !parents.has(from.id)).forEach(({ from, c }) => namedAbove(from).forEach(b => loops.push({ bird: c.bird, field: c.k, id: b.id })));
        const told = new Set();
        // 使わなかった祖先は、名前も添える（この回に作った記録の番号は、保存しなければ、どこにも残らない）
        const nameOf = id => { const b = ix.get(id); return b && !b.blank ? birdTag(b) : null; };
        return { loops, renamed, named, unused: unused.filter(x => { const key = JSON.stringify([x.bird.id, x.field, x.id]); return !told.has(key) && told.add(key); }).map(x => ({ ...x, name: nameOf(x.id) })) };
    },

    /** この祖先の記録を、血統に使っている登録済みの個体の番号: 子孫をたどって、最初に当たる登録の個体（自身が登録の個体なら、自身）。その先の子孫は、その個体の記録を通して読む */
    _below(ix, id, young = this._young(ix)) {
        const seen = new Set([id]);
        for (const x of seen) if (!ix.isBird(x)) (young.get(x) || []).forEach(y => seen.add(y));
        return [...seen].filter(x => ix.isBird(x));
    },
    /** 親の番号 → 子の番号の一覧。何羽もたどるときは、1度だけ作って _below に渡す（ix の父母を書き替えたら、作り直す） */
    _young(ix) { const young = new Map(); for (const b of ix.all()) new Set([b.sire, b.dam]).forEach(up => { if (up) young.set(up, [...(young.get(up) || []), b.id]); }); return young; },

    /** 記録の、確かめた値 [[座位, 値], …]（「不明」の一覧にある座位は、値が書いてあっても不明）。保存した記録の遺伝子型は、どれもサーバーが読んだもの（_take）で、一覧を必ず持つので、答えはサーバーの GeneticsCalculator::recordedLoci と同じになる（js-check が照合する） */
    knownLoci(b) { const unknown = GenoData.unknownLoci(b?.genotype); return GenoData.loci().filter(l => b?.genotype?.[l] && !unknown.includes(l)).map(l => [l, b.genotype[l]]); },
    /** 記録の見た目の言っていること: 確かめた遺伝子型・選んだ羽色・独自の羽色名（書いていなければ空）と、その欄の呼び名 */
    _looks(b) { const loci = this.knownLoci(b); return [[loci.length ? JSON.stringify(loci) : '', 'cert_genotype'], [b?.observed?.baseColor || '', 'cert_phenotype'], [b?.phenotype || '', 'cert_phenotype']]; },
    /** from の言っていることのうち、into が同じことを言っていないもの（欄の名前の一覧） */
    unlike(from, into) {
        const theirs = this._looks(into);
        return [...new Set(this._looks(from).filter(([said], i) => said && said !== theirs[i][0]).map(([, key]) => uiText(key)))];
    },

    /** into で空いている親・遺伝子型・近親の世代数を、同じ鳥の記録 from から入れる。into に書いてある親のほうが正しい。入れたものの名前を返す。使わなかったものは lost に足す。counted: into の世代数は、0 でも書いてある値 */
    _fill(ix, into, from, lost = [], counted = false) {
        const kept = [];
        GenoData.parents().forEach(side => {
            const theirs = ix.get(from[side]), ours = ix.get(into[side]);
            if (!theirs || theirs === ours) return;
            if (ours && !ours.blank) { if (theirs.blank) this._join(ix, theirs, ours); else if ((ix.isBird(theirs.id) && ix.isBird(ours.id)) || !this._callings(theirs).some(v => this._calls(v, ours))) lost.push(labelled(this.positionName(side), `${birdTag(theirs)} → ${birdTag(ours)}`)); return; }
            if (this._leads(ix, theirs.id, into.id)) return;
            into[side] = theirs.id;
            if (ours) this._join(ix, ours, theirs);
            if (!theirs.blank) kept.push(labelled(this.positionName(side), birdTag(theirs)));
        });
        // 遺伝子型と羽色: into が何も言っていない（どの座位も不明）なら from の記録に戻す。into が別の値を言っていれば、そちらが正しい
        const sex = this._sexOf(into, ix), genotype = GenoData.ofSex(from.genotype, sex), now = { ...into, genotype: GenoData.ofSex(into.genotype, sex) || into.genotype };   // from の性別が分からなければ、into の性別では成り立たない値のことがある
        if (from.genotype && genotype) from = { ...from, genotype };   // 比べるのも、入れるのも、into の性別の書き方で
        const unlike = this.unlike(from, now), theirs = this._looks(from);
        const free = !!genotype && this._sexMay(this._sexOf(from, ix), this._sexOf(into, ix)) && this._looks(now).every(([said], i) => !said || said === theirs[i][0]);
        if (unlike.length && free) Object.entries({ genotype: from.genotype, observed: from.observed, phenotype: from.phenotype }).forEach(([k, v]) => { if (v) into[k] = v; });
        (free ? kept : lost).push(...unlike);
        if (from.inbreedingGen && from.inbreedingGen !== into.inbreedingGen) {
            const text = labelled(uiText('inbreeding_gen'), from.inbreedingGen);
            if (into.inbreedingGen || counted) lost.push(text); else { into.inbreedingGen = from.inbreedingGen; kept.push(text); }
        }
        return kept;
    },

    /** 登録から消した個体 gone が、登録（bird）に戻った: 記録を1つにし、性別が替わっていれば、子の父母の欄を移す。どの口（登録画面・控え・表）から戻っても、ここを通る。whole: 空の欄も、利用者が見て決めた値なので、前の記録で埋めない */
    _revive(ix, gone, bird, { whole = false, counted = false } = {}) {
        const { kin } = ix.data, lost = [];
        kin.splice(kin.indexOf(gone), 1);
        const kept = whole ? [] : this._fill(ix, bird, gone, lost, counted);
        if (gone.sex !== bird.sex) this._swapMovedParents(ix, bird.id);
        return { kept, lost };
    },

    /** 2つの記録が同じ鳥だった: from（kin）の子を into の子にし、into で空いている欄を from で埋めて、from を消す（番号の引き継ぎは、登録の joined に残す。idNow がたどる）。どちらかが、もう一方の祖先なら、同じ鳥ではないので何もしない。入れたものの名前か、null */
    _join(ix, from, into, lost = []) {
        if (from === into || ix.get(from.id) !== from || this._leads(ix, from.id, into.id) || this._leads(ix, into.id, from.id)) return null;
        from = { ...from, sex: this._sexOf(from, ix) };   // 性別は、どの欄に書かれているかからも読む。つなぎ替える前に
        const was = ix.get(from.id);
        for (const b of ix.all()) GenoData.parents().forEach(side => { if (b[side] === from.id) b[side] = into.id; });
        ix.drop(was); ix.parents = null;
        if (!from.blank) (ix.data.joined ||= {})[from.id] = into.id;
        if (was.written) this._formerly(ix, { ...was, id: into.id });
        return this._fill(ix, into, from, lost);
    },

    /** 記録 id が、前に name・code と呼ばれていたこと（手で書いた祖先の名前を直した・登録の個体につないだ）を控える。番号の無いファイルを読み直したときに、前の名前で書いた親を同じ親と読む（_twins）ためだけに使う */
    _formerly(ix, { id, name, code }) { (ix.data.formerly ||= []).push({ id, name: name || '', code: code || '' }); },

    /**
     * 保存する形にそろえる: 血統欄の形で書かれた個体（見本・取り込んだファイル）を1羽ずつの記録にし、もう誰の祖先でもない kin を外す。
     * 返すのは _write の答え。消した個体の記録とまとめたら、tell(個体, 入れたもの, 使わなかったもの) を呼ぶ（counted は、世代数の書いてある個体の番号）
     */
    _tidy(data, tell = () => {}, counted = new Set(), names = {}) {
        data.kin = (Array.isArray(data.kin) ? data.kin : []).filter(k => this._isKin(k));
        const ix = this._index(data), sides = GenoData.parents();
        data.birds.forEach(b => sides.forEach(side => { b[side] = b[side] || null; }));
        const loose = data.birds.filter(b => b.pedigree || sides.some(side => b[side] && (typeof b[side] !== 'string' || !ix.get(b[side]))));
        const said = this._write(ix, this._namePicks(ix, loose.map(bird => ({ bird, line: this._takeLine(bird), own: true })), names));
        data.kin.filter(k => ix.isBird(k.id)).forEach(k => { const bird = ix.get(k.id), { kept, lost } = this._revive(ix, k, bird, { counted: counted.has(k.id) }); tell(bird, kept, lost); });   // 登録された: 記録は1つにする
        const used = this._above(ix, data.birds.flatMap(b => [b.sire, b.dam]));
        data.kin = data.kin.filter(k => used.has(k.id));
        // 前の名前の控えは、その記録（まとめた先）が居るあいだだけ持つ
        if (data.formerly) { const here = new Set([...data.birds, ...data.kin].map(b => b.id)), kept = data.formerly.filter(t => here.has(this._heir(data.joined, t.id, id => here.has(id)))); if (kept.length) data.formerly = kept; else delete data.formerly; }
        // 名前も親も分からず、1羽の親でしかない祖先は、何も言っていない: 外す（残すと、あとでファイルの記録を書くときに、輪になって書けないことがある）
        for (let idle = true; idle;) {
            const all = [...data.birds, ...data.kin], young = id => all.filter(b => sides.some(side => b[side] === id)), empty = data.kin.filter(k => k.blank && !sides.some(side => k[side]) && young(k.id).length < 2);
            idle = empty.length > 0;
            empty.forEach(k => { young(k.id).forEach(b => sides.forEach(side => { if (b[side] === k.id) b[side] = null; })); data.kin.splice(data.kin.indexOf(k), 1); });
        }
        return said;
    },

    /** 画面と計算が読む形: 1羽の記録に、父母の番号からたどった血統欄と、父・母の名前とコードを付ける */
    _resolved(bird, ix) {
        const named = side => { const ref = ix.get(bird[side]); return ref && !ref.blank ? { id: ref.id, name: ref.name || '', code: ref.code || '' } : null; };
        return { ...bird, sex: this._sexOf(bird, ix), sire: named('sire'), dam: named('dam'), pedigree: this._lineOf(bird, ix) };
    },

    /**
     * その個体の性別。記録が「不明」でも、だれかの父ならオス、だれかの母ならメス（両方の欄に居る個体と、遺伝子型がその性別では成り立たない個体は、不明のまま）。
     * 一覧・登録画面・血統書・計算は、どれもこの性別で読む
     */
    _sexOf(bird, ix) {
        if (GenoData.isSexed(bird.sex)) return bird.sex;
        if (!ix.parents) ix.parents = Object.fromEntries(GenoData.parents().map(side => [side, new Set([...ix.all()].map(b => b[side]))]));
        const as = Object.keys(ix.parents).filter(side => ix.parents[side].has(bird.id) && this._fits(bird, GenoData.sexAt(side)));
        return as.length === 1 ? GenoData.sexAt(as[0]) : GenoData.unsaid();   // 読めない値（壊れた控え）も「不明」
    },

    /** 記録に書いてある性別（親の欄から読んだ性別は入れない）。外へ書き出すのはこちら */
    recordedSex(bird) { return this._now().ix.get(bird.id)?.sex ?? GenoData.unsaid(); },

    /** 登録から読んだ個体は、書き換えられない形で渡す。直すのは、変えた写し（{ ...bird, 欄: 値 }）を updateBird に渡す道だけ */
    _sealed(v) {
        if (v && typeof v === 'object' && !Object.isFrozen(v)) { Object.freeze(v); Object.values(v).forEach(x => this._sealed(x)); }
        return v;
    },

    /** いまの登録を読む形にしたもの { birds, byId, kin, ix }。保存した文字列が同じあいだは、同じ答えを使い回す（書き換えられない。以前は、呼ぶたびに全部を読み直し、500羽の自動配置が8秒固まった） */
    _now() {
        const was = this._snapshot, raw = was?.held ? null : this._read(this.STORAGE_KEY);
        if (was?.now && (was.held || raw && was.raw === raw && was.key === this.STORAGE_KEY && !this._locked.has(this.STORAGE_KEY))) return was.now;   // 止めた印のある間は読み直し、読めれば印を消す
        const data = this.load() || this._empty();
        const ix = this._index(data), birds = this._sealed(data.birds.map(b => this._resolved(b, ix))), now = { data, ix, birds, byId: new Map(birds.map(b => [b.id, b])),
            kin: this._sealed(data.kin.filter(k => !k.blank).map(k => ({ ...this._shape({}), ...this._resolved(k, ix), away: true }))) };
        if (was?.held) was.now = now;
        else { this._sealed(data); this._snapshot = raw && !this._locked.has(this.STORAGE_KEY) ? { raw, key: this.STORAGE_KEY, now } : null; }   // 読めない部分のある登録は、そのたびに読んで知らせる
        return now;
    },


    /** 登録の写しに、この個体の血統（line）を書いてみたもの { data, ix, bird, said（_write の答え） }。保存はしない */
    _attempt(id, line, shown, force, sex, picks = {}) {
        const now = this.load() || this._empty(), data = { ...now, birds: now.birds.map(b => ({ ...b })), kin: (now.kin || []).map(k => ({ ...k })) };
        let bird = data.birds.find(b => b.id === id);
        if (!bird) data.birds.push(bird = this._shape({ id: this.PLACE + 'new' }));
        if (sex !== undefined) Object.assign(bird, { sex });
        const ix = this._index(data);
        return { data, ix, bird, said: this._write(ix, [{ bird, line, shown, own: true, force, picks }]) };
    },
    /** 登録画面の下書きの、相を聞くときに送る記録（kinOf）。保存したあとに聞くのと同じ記録になるように、保存したつもりの登録から作る（以前は、欄を空にした祖先が、保存するまで残った） */
    draftKin(id, sex, entered, shown, picks) {
        const { data, bird } = this._attempt(id, entered, shown, false, sex, picks);
        return this._supposing(data, () => this.kinOf({ id: bird.id, sex, pedigree: this._lineOf(bird, this._now().ix) }));
    },
    /** 登録が data だったとして、fn の答え（保存はしない） */
    _supposing(data, fn) {
        const was = this._snapshot;
        this._tidy(data);
        this._snapshot = { data, now: null, held: true };
        try { return fn(); } finally { this._snapshot = was; }
    },
    /** その個体（id）を消したあとの、bird の相の答え（消す確認が、手がかりが減るかを見る） */
    phasesWithout(id, bird) { return this._askPhases(this._supposing(this._without(id).data, () => this.kinOf(bird))); },

    /**
     * 登録画面の血統（entered。shown は画面に出していた値）を保存したら、どうなるか（保存はしない）
     * @return {{ pedigree: Object, fixed: string[], loop: ?Object, unused: Array, renamed: Array, recorded: Object }} fixed: 登録済みの個体の記録にあるので、この画面では直せない位置。recorded: 選んである父母から、いまの登録でたどった血統
     */
    tryPedigree(id, entered, shown = {}, force = false, picks = {}) {
        // まだ保存していない祖先（この下見で作った記録）は、番号ではなく、書いた文字で返す（下見の番号は、登録に無い）
        const here = this._now().ix, { ix, bird, said } = this._attempt(id, entered, shown, force, undefined, picks), pedigree = Object.fromEntries(Object.entries(this._lineOf(bird, ix)).map(([k, up]) => [k, up && !here.get(up) && ix.get(up).written ? birdTag(ix.get(up)) : up])), only = this._attempt(id, { sire: entered.sire, dam: entered.dam }, {}, force, undefined, picks);
        const fixed = Object.keys(pedigree).filter(k => { const child = pedigree[GenoData.placeStep(k)[0]]; return child && ix.isBird(child) && pedigree[k] && ix.get(pedigree[k]) && !ix.get(pedigree[k]).written; });
        said.loops.forEach(({ field, id: up }) => { pedigree[field] = up; });   // 輪になる欄は、断る文を出すために残す
        return { pedigree, fixed, loop: said.loops[0] ? { ...said.loops[0], name: ix.get(said.loops[0].id) && !ix.get(said.loops[0].id).blank ? birdTag(ix.get(said.loops[0].id)) : undefined } : null, unused: said.unused.map(x => ({ ...x, name: x.name || x.id })), renamed: said.renamed, recorded: this._lineOf(only.bird, only.ix), ask: this._sameNames(here, ix, bird, said.named, picks, (field, kin) => !this._attempt(id, entered, shown, force, undefined, { ...picks, [field]: kin }).said.loops.length) };
    },
    /**
     * 文字だけで書いて新しい1羽にした祖先 named のうち、同じ鳥かを利用者に聞くもの（ここは、聞く相手を挙げるだけ。決めるのは答え）。もう答えた位置（picks にある）は挙げない
     * may(位置, 番号): その位置をその記録にしても、輪にならないか（輪になる相手は、同じ鳥ではありえないので、聞かない）
     * @return {{ hands: Array, twice: Array }} hands: もうある手書きの祖先と、名前かコードが同じ { field, text, kin: [{ id, tag, places: この個体の血統でその祖先の居る位置, birds: その祖先を持つ、ほかの個体 }] }。twice: 同じ保存の中で、同じ性別の欄に2か所以上書いた同じ文字 { text, fields }
     */
    _sameNames(here, ix, bird, named, picks, may) {
        const open = named.filter(n => !(n.field in picks)), groups = new Map(), line = this._lineOf(bird, ix), was = here.get(bird.id) ? this._lineOf(here.get(bird.id), here) : {}, placesOf = id => [line, was].map(l => Object.keys(l).filter(at => l[at] === id)).find(list => list.length) || [];   // その祖先の居る位置: 書いた血統に無ければ（元の欄から消した）、保存してある血統での位置
        const hands = open.map(n => ({ field: n.field, text: n.text, kin: this._namesakes(ix, n.sex, ix.get(n.id)).filter(k => k.id !== n.id && here.get(k.id) && may(n.field, k.id)).map(k => ({ id: k.id, tag: birdTag(k), places: placesOf(k.id), birds: this._below(ix, k.id).filter(id => id !== bird.id).map(id => ix.get(id)) })) })).filter(x => x.kin.length);
        // 同じ文字の2か所: もうある祖先とは「別の鳥」と答えた欄も入れる。真上・真下の欄（親子の位置）に並ぶときは、下の欄だけを聞く（_askable）
        named.filter(n => !(n.field in picks) || picks[n.field] === this.PICK_APART).forEach(n => { const at = this._nameAt(n.sex, n.text); groups.set(at, [...(groups.get(at) || []), n]); });
        return { hands, twice: [...groups.values()].map(g => this._askable(g, n => n.field)).filter(g => g.length > 1).map(g => ({ text: g[0].text, fields: g.map(n => n.field) })) };
    },

    /** 父（母）が別の個体に替わったら、前の父（母）につながる祖先を外す。不明だった父（母）が分かっただけなら、手で入力した祖先は残す */
    dropReplacedParent(pedigree, previous) {
        const out = { ...pedigree };
        GenoData.parents().forEach(side => this.dropAbove(out, side, (previous || {})[side], out[side]));
        return out;
    },

    /** 血統欄の place に居た was が、別の個体 now に替わった: その先に書いてある祖先は別の個体のものなので外す（規則はここだけ。家系図も使う）。was が無ければ、同じ個体の名前が分かっただけなので残す */
    dropAbove(pedigree, place, was, now) {
        if (was && was !== (now || null)) Object.keys(pedigree).filter(k => GenoData.isAbove(k, place)).forEach(k => { pedigree[k] = null; });
    },

    // ========================================
    // 記録の読み（genetics.php の BirdRecord の答え）
    // ========================================

    /** 1羽の記録の欄と、書かれていないときの値（記録の欄の一覧は、ここだけ）。登録・取り込み・デモ・読み込みのどの道も、_shape でこの形にする */
    _RECORD: { id: '', name: '', code: '', sex: GenoData.unsaid(), birthDate: '', sire: null, dam: null, lineage: '', observed: {}, genotype: {}, inbreedingGen: 0, notes: '' },
    /** 値を親の記録から導いた座位 */
    derivedLoci: b => (Array.isArray(b.fromParents) ? b.fromParents : []).filter(l => GenoData.loci().includes(l)),
    /** 書かれていなければ、欄ごと持たない欄 → 持つか。status: 繁殖に使えない個体だけ。fromParents: 親の記録から導いた座位（親を直したときに、見直す個体を言うため）。phenotype: 作れない羽色の名前だけ */
    _RARE: { pedigree: b => !!b.pedigree, phenotype: b => !!b.phenotype, status: b => BirdDB.isAway(b), fromParents: b => BirdDB.derivedLoci(b).length > 0, updatedAt: b => !!b.updatedAt },
    /** 記録の欄のうち、CSV に入らないもの → 呼び名の鍵。書き出したときに、画面で言う（番号・日時など、人が書かない欄は除く） */
    CSV_LACKS: { genotype: 'cert_genotype', sire: 'sire', dam: 'dam', pedigree: ['grandparents', 'great_grandparents'], inbreedingGen: 'inbreeding_gen', status: 'bird_status', familyMaps: 'saved_maps' },
    /** 登録していない祖先（kin）の欄。いつもある欄と、書かれているときだけ持つ欄（written: 手で書いた名前だけの祖先、blank: 名前の分からない祖先）。作る所はどこも _kinShape を通る */
    _KIN: ['id', 'name', 'code', 'sex', 'sire', 'dam'],
    _KIN_RARE: ['observed', 'genotype', 'inbreedingGen', 'phenotype', 'written', 'blank'],
    _kinShape(k) { return Object.fromEntries([...this._KIN.map(f => [f, k[f] || this._RECORD[f]]), ...this._KIN_RARE.filter(f => k[f]).map(f => [f, k[f]])]); },

    _shape(bird) {
        const plain = Object.entries(this._RECORD).map(([k, none]) => [k, bird[k] || (none && typeof none === 'object' ? { ...none } : none)]);
        return Object.fromEntries([...plain, ...Object.entries(this._RARE).filter(([, has]) => has(bird)).map(([k]) => [k, bird[k]])]);
    },

    /** 近親の世代数として読む。0 から正本の上限までの整数でなければ null。書かれていなければ 0 */
    readGenerations(value) {
        const n = value === '' || value === null || value === undefined ? 0 : !['number', 'string'].includes(typeof value) ? NaN : Number(value);
        return Number.isInteger(n) && n >= 0 && n <= GenoData.data().maxInbreedingGen ? n : null;
    },

    /** ファイル・見本に書いてあったままの記録のうち、サーバーに送る欄: sent の欄と、一覧に無い色の名前（名前・コード・メモは送らない） */
    _asWritten(bird) { return Object.fromEntries([...Object.keys(this.sent(null)), 'phenotype'].map(k => [k, bird[k]])); },

    /** 記録をまとめて1回で聞く（bird は、送る形にしたもの）。つながらない・答えが読めないときは例外 */
    async _askRecords(items) {
        if (!items.length) return [];
        const whole = (a, i) => a?.view && typeof a.view === 'object' && (items[i].do === 'view' || a.record?.genotype);
        const answer = await askServer(JSON.stringify({ action: 'records', items: items.map(i => ({ do: i.do, bird: i.bird })) }), a => a.items?.length === items.length && a.items.every(whole));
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
        if (!bird.phenotype || [...GenoData.namesIn(def), key && keyToLabel(key)].includes(bird.phenotype)) delete bird.phenotype;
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
    viewKey(bird) { return this.plain([bird.sex, bird.genotype, this.lookOf(bird)]); },

    /** 羽色の記録のうち、サーバーが見た目を読むのに使う欄（羽色と、だれが言った羽色か。濃さは、まだ座位へ移していない記録だけ） */
    lookOf(bird) { return Object.fromEntries(GenoData.data().lookFields.map(k => [k, bird?.observed?.[k] || ''])); },
    /** 個体の記録のうち、サーバーに送る欄。どの問い合わせも、記録はこの形で送る（取り込みだけは、ファイルに書いてあったまま送る） */
    sent(bird) { return { sex: bird?.sex || this._RECORD.sex, genotype: bird?.genotype || {}, observed: this.lookOf(bird) }; },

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
        if (!queue.soon) { queue.soon = true; setTimeout(() => this._readPending()); }
        return null;
    },

    /** もう聞いてある読み（無ければ undefined。聞きには行かない） */
    knownView(bird) { return this._views.get(this.viewKey(bird)); },

    /** たまっている分を聞く。quiet: 自分で繰り返すとき（つながらないことは、もう知らせてある） */
    async _readPending(quiet = false) {
        const { birds, draws } = this._queue;
        retryLater('views');
        if (!birds.size) return;
        this._queue = { birds: new Map(), draws: new Set(), soon: false };
        try { await this.views([...birds.values()]); }
        catch (e) {
            if (!quiet) this._emit('notice', askFailure(e), 'error');
            // つながり直したら、自分で読み直して描き直す（以前は「?」や前の言語の名前が、画面を開き直すまで残った）
            birds.forEach((bird, key) => this._queue.birds.set(key, bird)); draws.forEach(draw => this._queue.draws.add(draw));
            retryLater('views', e, () => this._readPending(true));
            return;
        }
        draws.forEach(draw => draw());
    },

    /** 個体の記録の読みを、聞いていないものだけ聞いてから返す。つながらないときは例外 */
    async views(birds) {
        const keyed = new Map(birds.map(b => [this.viewKey(b), b])), missing = [...keyed].filter(([key]) => !this._views.has(key) && !this._asking.has(key));
        if (missing.length) {
            const asked = this._askRecords(missing.map(([, bird]) => ({ do: 'view', bird: this.sent(bird) })))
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
        const answer = items.length ? await askServer(JSON.stringify({ action: 'form', items }), a => a.items?.length === items.length) : { items: [] };
        return answer.items;
    },

    /**
     * まとめて読むあいだ、保存データの読み直し（JSON の解析）を1回にする。fn の中は読むだけにする（同じ記録を使い回すため）。
     * 繁殖計画は個体を何千回も引くので、毎回読み直すと画面が8秒固まっていた
     */
    withSnapshot(fn) {
        const was = this._snapshot;
        if (was?.held) return fn();
        this._snapshot = { data: this.load(), now: null, held: true };
        try { return fn(); } finally { this._snapshot = was; }
    },

    /** 保存した文字列 → { data: 登録, broken: 読み飛ばした記録の数 }（保存した登録を読むのは、ここだけ）。何も無ければ null、読めなければ例外 */
    _parse(raw) {
        const data = raw ? JSON.parse(raw) : null;
        if (!data) return null;
        if (!Array.isArray(data.birds)) throw new Error('no birds list');
        const birds = data.birds.filter(b => this.isBird(b)), kin = Array.isArray(data.kin) ? data.kin.filter(k => this._isKin(k)) : [];   // 壊れた1件で、画面全体を止めない
        const broken = data.birds.length - birds.length + (Array.isArray(data.kin) ? data.kin.length - kin.length : data.kin ? 1 : 0);
        // 親の欄・そのほかの表の、読めない値も捨てて数える（以前は、1羽の親の欄が数字になっただけで、登録の全部が読めなくなった）
        const unused = [];
        [...birds, ...kin].forEach(b => { GenoData.parents().forEach(side => { b[side] = this._readParent(b[side], side, unused); }); if (isRecord(b.pedigree)) Object.keys(b.pedigree).forEach(k => { b.pedigree[k] = this._readParent(b.pedigree[k], k, unused); }); });
        const words = (o, keys) => isRecord(o) && keys.every(k => typeof o[k] === 'string'), fits = { formerly: v => Array.isArray(v) && v.every(t => words(t, ['id', 'name', 'code'])), joined: v => words(v, Object.keys(v || {})), settings: isRecord };
        Object.entries(fits).forEach(([k, fit]) => { if (!(k in data) || fit(data[k])) return; unused.push(k); if (k in this._empty()) data[k] = this._empty()[k]; else delete data[k]; });
        this._tidy(Object.assign(data, { birds: birds.map(b => this._shape(b)), kin }));
        return { data, broken: broken + unused.length };
    },

    load() {
        if (this._snapshot?.held) return this._snapshot.data;
        const raw = this._read(this.STORAGE_KEY);
        try {
            const read = this._parse(raw);
            if (!read?.broken) this._readable(this.STORAGE_KEY);
            if (read?.broken) this._keepBroken(this.STORAGE_KEY, raw, read.broken);   // 読めない記録は、次の保存で消える: その前に元の文字列を残す
            return read?.data || null;
        } catch (e) {
            console.error('BirdDB load error:', e);
            if (raw) this._keepBroken(this.STORAGE_KEY, raw);
            return null;
        }
    },

    /** この保存データを最後に開いた、アプリの部品の印。別の窓が新しい部品で開いたあと、古い窓が書くと、古い部品の知らない欄が欠ける。_claimed: この窓の印 */
    _claim() {
        try { Disk.write('local', SAVED.BUILD, APP_BUILD); } catch (e) { /* 空きが無い: いま入っている印を見張る */ }
        try { this._claimed = Disk.read('local', SAVED.BUILD); } catch (e) { /* 読めないことは _read が扱う */ }
    },
    _outdated() {
        try { const now = Disk.read('local', SAVED.BUILD); return !!now && this._claimed !== undefined && now !== this._claimed; } catch (e) { return false; }
    },

    /**
     * 上書きを止めている保存データの名前 → 理由（画面の文の名前）
     *   storage_unread: 読むこと自体が失敗した。「何も無い」とは違うので、読めるようになるまで上書きしない（以前は、1回の失敗で空の登録に替わった）
     *   storage_blocked: 読むことも書くこともできない（サイトの保存を禁じたブラウザ）
     *   storage_locked: 読めない中身を、別の名前で残せなかった（保存の空きが無い）。元の文字列を消さない
     */
    _locked: new Map(),
    _read(key) {
        try { const raw = Disk.read('local', key); if (['storage_unread', 'storage_blocked'].includes(this._locked.get(key))) this._lock(key, ''); return raw; }
        catch (e) { console.error('BirdDB: could not read', key, e); this._lock(key, this._canStore() ? 'storage_unread' : 'storage_blocked'); return null; }
    },
    /** 中身を読めた（何も無いのも）: 読めない中身が無くなったので、残すために止めていた上書きを解く */
    _readable(key) { if (this._locked.get(key) === 'storage_locked') this._lock(key, ''); },
    /** 上書きを止める・解く（why が ''）。理由が替わるのはここだけなので、帯を描く側は、いつもいまの理由と合う */
    _lock(key, why) {
        if ((this._locked.get(key) || '') === why) return;
        if (why) this._locked.set(key, why); else this._locked.delete(key);
        this._emit('locked');
    },
    /** 上書きを止めている理由（画面の文の名前）。止めていなければ ''。key を省くと、どれか1つでも */
    lockReason(key) {
        if (this._outdated()) return 'page_outdated';
        return (key ? this._locked.get(key) : [...this._locked.values()].sort()[0]) || '';
    },
    /** 帯に出す、保存できない理由。止めていなくても、いま書けなければ（空きが無い）言う */
    blockedWhy() { return this.lockReason() || (this._canStore() ? '' : 'storage_blocked'); },

    /** 読めなかった保存データの元の文字列を残した名前 → { told: 利用者に知らせたか, count: 読めなかった記録の数（全体が読めなければ 0） } */
    _broken: new Map(),
    /** まだ知らせていないもの [{ name, count }]。1つにつき1度だけ返す */
    takeBroken() {
        const fresh = [...this._broken].filter(([, x]) => !x.told);
        fresh.forEach(([, x]) => { x.told = true; });
        return fresh.map(([name, { count }]) => ({ name, count }));
    },
    /** 読めない保存データは、上書きする前に、元の文字列を別の名前で残す。残せなければ、上書きを止める。知らせは、画面の用意ができてから、画面の側が出す（broken） */
    _keepBroken(key, raw, count = 0) {
        const kept = key + '_broken';
        try {
            const same = Disk.names('local').find(k => k.startsWith(kept) && Disk.read('local', k) === raw);   // もう残してある（読むたびに写しを増やさない）
            const name = same || (Disk.read('local', kept) ? `${kept}_${Date.now()}` : kept);
            if (!same) Disk.write('local', name, raw);
            if (!this._broken.has(name)) this._broken.set(name, { told: false, count });
            this._lock(key, '');
        } catch (e) { console.error('BirdDB: could not keep the unreadable data:', e); this._lock(key, 'storage_locked'); }
    },

    // ── 登録が変わったことの知らせ ── 登録を変える側は画面を描き直さない。保存すると、ここから画面（onChange で受ける側）へ届く
    _listeners: [],
    onChange(redraw) { this.on('changed', redraw); },
    /** 出来事を受ける: changed（中身が変わった）・read（サーバーの読みが届いた。引数はデモを作り終えたか）・broken（読めない保存があった）・written（保存した・断った）・
     *  leave・enter（モードが替わる・デモを作り直す、その前と後。モードごとの作業を持つ画面が、控えて開く）・leaving（登録から消える個体。渡せなければ、その理由）・maps（控えの家系図。足した結果）・packing（書き出す家系図。いまの記録に付けたもの）・
     *  locked（上書きを止めた・解いた）・notice（利用者への一言。言葉と、toast の種類） */
    on(event, fn) { this._listeners.push([event, fn]); },
    _emit(event, ...values) {
        return this._hears(event).map(fn => fn(...values));
    },
    _hears(event) { return this._listeners.filter(([e]) => e === event).map(([, fn]) => fn); },
    _tellRead: () => BirdDB._emit('read', false),

    /** 登録の中身が変わった。このタブの保存は _put が呼ぶ。別のタブの変更は storageChanged、ページの復元は reopened が呼ぶ */
    changed(mode = this.getMode()) {
        this._revisions[mode] = (this._revisions[mode] || 0) + 1;   // 計画・健康評価の結果が、いまの登録と合っているかの目印
        if (mode === this.getMode()) this._announce();
    },
    _modeOf(key) { return Object.keys(this.MODES).find(m => this.MODES[m] === key); },
    /** 別の窓がこのブラウザの保存を書き替えた（key は書いた保存の名前。null は全部を消した）。前の中身を理由に止めていた上書きは解く（書く道は先に読むので、まだ読めなければ、そこで止まる） */
    storageChanged(key) { [...this._locked.keys()].filter(k => key === null || key === k).forEach(k => this._lock(k, '')); Object.keys(this.MODES).filter(m => key === null || key === this.MODES[m]).forEach(m => this.changed(m)); },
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

    /** 登録を保存し、保存できなければ、その理由を知らせる。保存できたか。told: 同じ鳥の記録をまとめた結果 { kept, lost }（書けたときだけ知らせる） */
    save(data, told = [], full = '') {
        const saved = this._store(this.STORAGE_KEY, data, full);
        if (saved) told.forEach(({ kept, lost }) => this.tellKept(kept, lost));
        return saved;
    },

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
    _content(bird, besides = []) { const { updatedAt, ...said } = bird; besides.forEach(k => { delete said[k]; }); return this.plain(said); },
    /** 中身を比べるための文字（表の欄の並びは見ない） */
    plain(value) {
        return JSON.stringify(value, (k, v) => (isRecord(v) ? Object.fromEntries(Object.keys(v).sort().map(n => [n, v[n]])) : v));
    },

    _stamp(key, data) {
        let old = null;
        try { old = this._parse(Disk.read('local', key))?.data; } catch (e) { /* 全体が読めない: load が元の文字列を残して知らせる */ }
        old = old || this._empty();
        const before = new Map(old.birds.map(b => [b.id, b])), at = new Date().toISOString();
        data.birds.forEach(b => {
            const was = before.get(b.id), same = !!was && this._content(was) === this._content(b);
            if (!b.updatedAt || (was && was.updatedAt === b.updatedAt && !same)) b.updatedAt = same && was.updatedAt || at;
        });
        const now = new Map([...data.kin, ...data.birds].map(b => [b.id, b])), ix = this._index(old), next = this._index(data), moved = b => { const n = now.get(b.id); return !n || n.sex !== b.sex || this._sexOf(n, next) !== this._sexOf(b, ix); };   // 性別は、親の欄から読んだものも（ほかの子の父になると、オスと分かる）
        return [...old.birds, ...old.kin.filter(k => !k.blank)].filter(moved).map(b => this.mapBird(this._resolved(b, ix))).filter(b => b.dbId);
    },

    _store(key, data, full) {
        const no = this._put(key, data);
        if (no) this._emit('notice', uiText(no === 'storage_full' && full || no), 'error');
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
        if (leaving.length && !this._hears('leaving').length) return 'calc_failed';   // 家系図を受け持つ側が読めていない: 消える個体の中身を渡せないので、書かない
        const give = () => (leaving.length ? this._emit('leaving', leaving).find(Boolean) || '' : ''), refused = give(), no = this.write(key, data);
        if (no) return no;
        const lost = refused && give();
        if (lost) this._emit('notice', uiText('leaving_lost', { reason: uiText(lost) }), 'error');
        this.changed(this._modeOf(key));
        return '';
    },

    /** このアプリが付ける番号の頭（登録の個体・名前の分からない祖先） */
    _ID: { bird: 'bird_', kin: 'kin_', demo: 'demo_' },
    _generateId() {
        return this._ID.bird + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    },

    _CODE_PREFIX: { user: 'GF', demo: 'DEMO' },
    _sexCode(sex) { return { male: 'M', female: 'F' }[sex] || 'U'; },

    /** 使ったことのある番号の、その年の最大の次。番号を直した・消した個体の番号も使わない: 紙の血統書や足環に残っている番号が、別の鳥を指す */
    generateCode(sex, data = this.load()) {
        const head = this._CODE_PREFIX[this._currentMode] + String(new Date().getFullYear()).slice(-2);
        return this._codeText({ head, sex: this._sexCode(sex), n: (Number(data?.settings?.lastNumber?.[head]) || 0) + 1 });
    },

    /** 自動で付けるコードの形。書くのは _codeText、見分けるのは _codeParts だけ: 読んだものを書き直して同じ文字にならないコードは、利用者が付けたもの */
    _codeText({ head, sex, n }) { return `${head}${sex}${String(n).padStart(3, '0')}`; },
    _codeParts(code) {
        const [, prefix, year, sex, n] = /^([A-Z]+)(\d\d)([A-Z])(\d{3,})$/.exec(code = nameKey(code).toUpperCase()) || [], parts = { prefix, head: prefix + year, sex, n: Number(n) };
        return Object.values(this._CODE_PREFIX).includes(prefix) && Number.isSafeInteger(parts.n + 1) && ['', ...GenoData.sexes()].some(s => this._sexCode(s) === sex) && this._codeText(parts) === code ? parts : null;
    },

    /** 自動で付ける番号の、使った最大を、年ごとに控える。数えるのはここだけ: どの道から保存しても _put が呼ぶ（登録・取り込み・祖先の控えのどれに書いてあっても） */
    _countNumbers(data, birds = [...data.birds, ...(data.kin || [])], numbers = {}) {   // numbers: 控えに書いてある、年ごとの最大
        const last = {}, said = [data.settings?.lastNumber, numbers].flatMap(o => (isRecord(o) ? Object.entries(o) : [])).map(([head, n]) => this._codeText({ head, sex: this._sexCode(), n }));
        [...said, ...birds.map(b => b.code)].forEach(code => {
            const own = this._codeParts(code);
            if (own) last[own.head] = Math.max(last[own.head] || 0, own.n);
        });
        data.settings = { ...data.settings, lastNumber: last };
    },

    /** つがいを組めるだけの個体が居ないときの知らせ { error, suggestion }（組めるなら null）。birds: その画面で選べる個体 */
    lack(birds) {
        if (!this.getAllBirds().length) return { error: uiText('no_birds'), suggestion: uiText('plan_no_birds_hint') };
        const count = sex => birds.filter(b => b.sex === sex).length, m = count('male'), f = count('female');
        return m && f ? null : this.needBoth(m, f);
    },
    /** 雌雄がそろわない知らせ（m・f は、いまの数） */
    needBoth(m, f) { return { error: uiText('plan_need_both_sex'), suggestion: uiText('plan_need_both_sex_hint', { m, f }) }; },

    /** 登録の全個体（_resolved の形）。withSnapshot の中では、同じ答えを使い回す */
    getAllBirds() { return this._now().birds; },

    getBird(id) { return this._now().byId.get(id) || null; },

    /** 登録から消した個体（手で書いた祖先は、書いた文字のほかに何も無いので入らない） */
    onceBirds() { return this.leftBirds().filter(k => !k.written); },

    /** 登録していない祖先（手で書いた祖先・登録から消した個体）。血縁と、同じ系統の続けがけの世代数を数えるためだけに要る */
    leftBirds() { return this._now().kin; },

    /** 登録の個体か、登録していない祖先の、1羽の記録。どちらにも無ければ null */
    recordOf(id) { const now = this.idNow(id); return this.getBird(now) || this.leftBirds().find(b => b.id === now) || null; },

    /** いまの番号。同じ鳥だと分かってまとめた記録の番号は、まとめた先（登録の joined）をたどる。番号は、別の窓や控えの家系図が、いつまでも持っている */
    idNow(id) { const { data, ix } = this._now(); return this._heir(data.joined, id, x => !!ix.get(x)); },
    /** 家系図に手で置いた個体 b（位置 place）の、登録での記録: その番号（b.id）の、いまの記録（名前を直しても、登録の個体とつないでも、付いていく）。番号が無い・その番号の記録が無ければ null（文字からは、どの記録かを決めない） */
    recordAt(b, place) { const { ix } = this._now(), own = b.id ? ix.get(this.idNow(b.id)) : null; return own && !own.blank && this._fits(own, GenoData.sexAt(place)) ? this.recordOf(own.id) : null; },
    /** 手で書いた個体 b の、書いてある呼び名（名前。無ければコード）。どちらも無い・「不明」なら '' */
    handNameOf(b) { return this._callings(b)[0] || ''; },
    /** 家系図に手で書く個体の、新しい番号（どの鳥かは、この番号。名前は欄） */
    handId() { return this._kinId(); },
    /** 2つの手書きの個体 { name, code } が、同じ鳥かを聞くほど似ているか（_namesakes と同じ決まり）: 名前・コード・「名前 (コード)」のどれかが同じで、両方に書いたコードが食い違わない */
    alike(a, b) { return this._callings(a).some(v => this._calls(v, b)) && !(a.code && b.code && !this.isUnknownName(a.code) && !this.isUnknownName(b.code) && nameKey(a.code) !== nameKey(b.code)); },
    /** 家系図に手で書いた個体 b（位置 place）と同じ鳥かを聞く相手 [{ id, tag, birds: その祖先を持つ個体 }]: もうある手で書いた祖先のうち、同じ名前・コードで呼べるもの（聞く相手を挙げるだけ。決めるのは答え） */
    handNamesakes(place, b) { const { ix } = this._now(), said = { name: this.isUnknownName(b.name) ? '' : b.name || '', code: this.isUnknownName(b.code) ? '' : b.code || '' }; return this._namesakes(ix, GenoData.sexAt(place), said).map(k => ({ id: k.id, tag: birdTag(k), birds: this._below(ix, k.id).map(id => ix.get(id)) })); },
    /**
     * 外のファイルの番号を、いまの番号にする: 書き出したあとで、登録の個体と「同じ鳥」とまとめた番号は、その個体。まとめる前の番号の個体が、まとめた先と両方ともファイルに居れば、まとめた先のほうを残す。まとめた先が居なければ、先に書いてあるほう（外した個体を返す）。
     * 名前を直しただけの手書きの祖先と、ファイルでは名前の分からない祖先は、ファイルのまま（控えに置き換えるときは、控えの血統に戻す）
     */
    _toNow(birds, kin) {
        const { data, ix } = this._now(), here = x => !!ix.get(x), own = new Set(birds.map(b => b.id)), nameless = new Set(kin.filter(k => k.blank).map(k => k.id)), to = id => { const now = this._heir(data.joined, id, here); return nameless.has(id) || ix.get(now)?.written ? id : now; }, at = new Set(), dropped = birds.filter(b => { const id = to(b.id), again = (id !== b.id && own.has(id)) || at.has(id); if (!again) at.add(id); return again; });
        const now = v => (v && typeof v === 'object' ? { ...v, id: v.id && to(v.id) } : v && to(v));
        [...birds, ...kin].forEach(b => {
            GenoData.parents().forEach(side => { b[side] = now(b[side]); });
            Object.assign(b, isRecord(b.pedigree) ? { pedigree: Object.fromEntries(Object.entries(b.pedigree).map(([k, v]) => [k, now(v)])) } : {}, to(b.id) !== b.id ? { id: to(b.id), ...(b.written ? { written: false } : {}) } : {});
        });
        return dropped;
    },
    /** joined をたどった先の番号。その番号の記録が（控えから戻って）居れば（here）、そこで止まる */
    _heir(joined, id, here) { const seen = new Set(); while (joined?.[id] && !here(id) && !seen.has(id)) { seen.add(id); id = joined[id]; } return id; },

    /**
     * 問い合わせに送る記録 { ids: seeds の番号, birds: seeds と、親子のつながりでつながる全員 }。何段でもたどる: 家族の記録から決まることを、相の推定・組の評価・繁殖計画が同じに答える。
     * 登録から消した個体の控えも入れる。seeds（登録画面で直している途中の記録でもよい）と placed（家系図に置いた個体）は、登録の記録の代わりに、渡した中身で送る
     */
    kinRecords(seeds, placed = []) {
        return this.withSnapshot(() => {
            const { record, above, everyone, isBlank } = this.numbering(), records = new Map(everyone().map(r => [r.id, r])), kept = new Set(this.getAllBirds().map(b => record(b).id));
            const near = new Map(), join = (a, b) => near.set(a, [...(near.get(a) || []), b]), given = new Map(), known = new Map();   // known: 名前の分からない祖先 → 別の欄で分かった、その1羽
            // 1羽の父母が2通りに書いてあれば、先の方。片方だけが「名前の分からない1羽」なら、もう片方
            const meet = (first, second) => Object.fromEntries(GenoData.parents().map(side => {
                const [x, y] = [first[side], second[side]];
                if (!x || !y || x === y || isBlank(x) === isBlank(y)) return [side, x || y];
                known.set(...(isBlank(x) ? [x, y] : [y, x]));
                return [side, isBlank(x) ? y : x];
            }).filter(([, id]) => id));
            const mine = [...seeds, ...placed].map((b, i) => ({ ...b, id: b.id || `${this.PLACE}new${i}` })), sent = mine.map(record);
            sent.forEach(r => given.set(r.id, given.has(r.id) ? { ...given.get(r.id), pedigree: meet(given.get(r.id).pedigree, r.pedigree) } : r));
            given.forEach((r, id) => records.set(id, r));
            // 渡した個体の血統に出ている祖先の父母。渡した個体と登録の個体に書いてある父母は、その記録が正しい
            mine.flatMap(above).forEach(r => {
                const old = records.get(r.id);
                records.set(r.id, old ? { ...old, pedigree: kept.has(r.id) || given.has(r.id) ? meet(old.pedigree, r.pedigree) : meet(r.pedigree, old.pedigree) } : r);
            });
            known.forEach((id, blank) => {   // 分かった1羽に、父母を引き継ぐ（引き継いで、その上が分かることもある）
                const from = records.get(blank)?.pedigree || {}, to = records.get(id) || { id, ...this.sent({}), inbreedingGen: 0, pedigree: {} };
                records.delete(blank); records.set(id, { ...to, pedigree: meet(to.pedigree, from) });
            });
            if (known.size) records.forEach((r, id) => records.set(id, { ...r, pedigree: Object.fromEntries(Object.entries(r.pedigree).map(([side, p]) => { while (known.has(p)) p = known.get(p); return [side, p]; })) }));
            records.forEach(r => Object.values(r.pedigree).forEach(p => { join(r.id, p); join(p, r.id); }));
            const ids = sent.slice(0, seeds.length).map(r => r.id), found = new Set(ids);
            found.forEach(n => (near.get(n) || []).forEach(x => found.add(x)));   // 足した番号も、続けてたどる
            return { ids, birds: [...found].map(n => records.get(n)).filter(Boolean) };
        });
    },
    /** 1羽の相（連鎖する座位の並べ方）を聞くときに送る記録 { id, birds }。つがう相手も渡せば、その番号（mate）と、相手の親子の記録も */
    kinOf(bird, mate = null) { const { ids: [id, other], birds } = this.kinRecords(mate ? [bird, mate] : [bird]); return { id, ...(mate && { mate: other }), birds }; },

    /** 同じことの問い合わせ { genotype（届くまで null）, phases: 並べ方を記録していない組 → 親子の記録から1つに決まるか, pair: 相手（mate）との並べ方の組の重み（独立な組は載らない）, wait（答えの約束） }。登録が変わるまでは同じ答えを使い、つながらなかった分は次に聞き直す */
    _phases: new Map(),
    phases(bird, mate = null) {
        const now = this.stamp(), key = JSON.stringify([now, ...[bird, mate].map(b => b && [b.id, this.viewKey(b)])]), known = this._phases.get(key);
        if (known) return known;
        const mine = { genotype: null, phases: {}, pair: {} };
        for (const old of this._phases.keys()) if (JSON.parse(old)[0] !== now) this._phases.delete(old);
        this._phases.set(key, mine);
        mine.wait = this._askPhases(this.kinOf(bird, mate)).then(answer => Object.assign(mine, answer)).catch(e => { this._phases.delete(key); throw e; });
        return mine;
    },

    _askPhases(kin) { return askServer(JSON.stringify({ action: 'phases', ...kin }), a => [a.genotype, a.phases, a.pair].every(isRecord)); },

    /** 個体のいまの状態。'' は繁殖に使える。ほかは、繁殖計画の候補から外す（血統・一覧には残る） */
    isAway(bird) { return GenoData.data().awayStatuses.includes(bird?.status); },

    /** 登録に無い祖先の名前とコード。無ければ null */
    keptRef(id) { const b = this._now().ix.get(id); return b && (b.name || b.code) ? b : null; },

    /** その番号の個体か、登録に無い祖先。どちらでも無ければ null（名前を出すときは、ここに聞く） */
    known(id) { return this.getBird(id) || this.keptRef(id); },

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
        const gone = back && data.kin.find(k => k.id === back);
        if (gone && bird.whole) bird = { ...bird, sex: this._sexSaid(bird.sex, gone, this._index(data)) };
        const newBird = this._newRecord(bird, back || this._generateId()), told = [], line = this._takeLine(newBird);
        data.birds.push(newBird);
        const ix = this._index(data);
        this._write(ix, [{ bird: newBird, line, shown: bird.shown, own: true, apart: bird.apart, force: bird.force, picks: bird.picks || {} }]);
        if (gone) told.push(this._revive(ix, gone, newBird, { whole: bird.whole }));
        told.push(this._applyLinks(ix, bird.links, newBird));
        return this.save(data, told) ? this.getBird(newBird.id) : null;
    },

    /** 登録の入力（遺伝子型と羽色は、サーバーの答え）から、保存する記録を作る（保存はしない）。data は、足す先の登録（まとめて足す間は、まだ保存していないもの） */
    _newRecord(bird, id, data) {
        // 登録から消した個体が戻るときは、コードを書いていなければ、前のコードのまま（ほかの個体が使っていなければ）。画面で消した（whole）なら付け直す
        const { birds = [], kin = [] } = data || this.load() || {}, had = !bird.whole && kin.find(k => k.id === id)?.code, free = had && !birds.some(b => b.id !== id && this._calls(had, { name: b.code }));
        return this._shape({ ...bird, id, code: bird.code || (free && had) || this.generateCode(bird.sex, data) });
    },

    /** 血統欄（親から曾祖父母まで）にこの個体が書かれている個体 */
    descendantsOnRecord(id) {
        return this.getAllBirds().filter(b => b.id !== id && Object.values(b.pedigree).includes(id));
    },

    /** この個体を祖先に持つ個体（登録済みと、登録していない祖先） */
    writersOf(id) { return [...this.descendantsOnRecord(id), ...this.leftBirds().filter(b => b.id !== id && Object.values(b.pedigree).includes(id))]; },

    PLACE: 'place:',   // 家系図の、名前の無い個体の番号の頭
    PICK_NEW: '+',   // 祖先の欄の答え（picks）の、「同じ印の欄と同じ、新しい1羽」の頭
    PICK_APART: 'apart',   // 祖先の欄の答え: 聞かれて、別の鳥と答えた（新しい1羽）

    /**
     * その場かぎりの通し番号。of(id) は番号、record(bird) は送る形（使う欄は infer.php の受け口の表 Api::ASKS）、above(bird) は bird の血統に出ている祖先の、父母だけの記録、isBlank(id) は名前の分からない祖先か、everyone() は登録と、登録していない祖先の全員。
     * 送る記録が持つのは父母だけ。その上は祖先の記録が持つ。名前の分からない祖先も、その上か、ほかの子が分かっていれば1羽として送る（blank）
     */
    numbering() {
        // 登録に無い番号（家系図の画面で書いた祖先の番号など）は、その番号の1羽（文字から、同じ鳥と決めない）。「不明」と書いた祖先は、記録に入れるとき（this._write）と家系図に置くとき（家系図の側）に、書いていないのと同じになっている
        const { ix } = this._now(), find = (id, at) => { const b = this._byNumber(ix, String(id), at); return b && !b.blank ? b.id : null; }, blanks = new Set(), nobody = id => { blanks.add(id); return id; }, numbers = new Map(), number = k => { if (!numbers.has(k)) numbers.set(k, 'b' + (numbers.size + 1)); return numbers.get(k); };
        // at は、その名前が書いてある欄（sire_dam など）。雄の欄と雌の欄に同じ名前があっても、同じ1羽ではない
        const of = id => number('#' + id), ancestor = (id, at) => { if (!id) return null; const found = String(id).startsWith(this.PLACE) ? id : find(id, at); return found ? of(found) : number(GenoData.sexMark(GenoData.sexAt(at || 'sire')) + id); };
        const sideOf = bird => GenoData.sideOf(bird.sex), numberOf = bird => (bird.id == null ? undefined : ix.get(bird.id)?.blank ? of(bird.id) : ancestor(bird.id, sideOf(bird)) || of(bird.id));
        // 血統の1つの位置（at。本人は ''）の、父母の番号。書いていない側は、登録で名前の分からない祖先になっているか、その上が書いてあれば、名前の分からない1羽
        const parents = (bird, at = '') => {
            const line = bird.pedigree || {}, own = at ? line[at] : bird.id, out = {};
            GenoData.parents().forEach(side => {
                const place = GenoData.upPlace(at, side), blank = ix.get((own && this._byNumber(ix, own, at ? GenoData.placeStep(at)[1] : sideOf(bird)))?.[side]);
                const higher = Object.keys(line).some(k => line[k] && k !== place && GenoData.isAbove(k, place));
                const id = line[place] ? ancestor(line[place], place) : blank?.blank ? nobody(of(blank.id)) : higher ? nobody(number(`${this.PLACE}${bird.id}:${place}`)) : null;
                if (id) out[side] = id;
            });
            return out;
        };
        const above = bird => GenoData.ancestors().map(place => {
            const [below, side] = GenoData.placeStep(place), id = parents(bird, below)[side], pedigree = id ? parents(bird, place) : {}, line = bird.pedigree || {};
            return Object.keys(pedigree).length ? { id, ...this.sent({ sex: GenoData.sexAt(place) }), inbreedingGen: 0, pedigree, ...(line[place] ? {} : { blank: true }) } : null;
        }).filter(Boolean);
        const record = bird => ({ id: numberOf(bird), ...this.sent(bird), inbreedingGen: bird.inbreedingGen || 0, pedigree: parents(bird), ...(bird.blank ? { blank: true } : {}) });
        const nameless = () => [...ix.all()].filter(k => k.blank).map(k => record({ ...k, pedigree: this._lineOf(k, ix) }));
        return { of, ancestor, record, above, isBlank: id => blanks.has(id), everyone: () => [...[...this.getAllBirds(), ...this.leftBirds()].map(record), ...nameless()] };
    },

    // ── 「同じ鳥か」の規則 ── 名前・コード・手で書いた祖先の文字を比べるのは、どこでもこの3つを使う（送る番号は numbering）

    /** 「分からない」と書いた文字か（どの言語の画面でも）。同じ文字が2か所にあっても、同じ1羽ではない */
    isUnknownName(value) {
        const key = nameKey(value).replace(/^[(\[（]+|[)\]）]+$/g, '');
        return /^[\s?？\-‐-―−ー_.…・*/~〜xX×]*$/.test(key) || UNKNOWN_WORDS.has(key);
    },

    /** 登録に居ない祖先 kin と、この個体が同じ鳥でありうるか: 名前かコードが同じで、つないでもありえない親子（自分の祖先・子孫になる、先に生まれた子が居る）にならない */
    _maySame(ix, kin, { id, name, code, birthDate, pedigree }) {
        return this._callings({ name, code }).some(v => this._calls(v, kin)) && !Object.values(pedigree || {}).some(up => up && this._leads(ix, up, kin.id))
            && !(id && (this._leads(ix, id, kin.id) || this._leads(ix, kin.id, id))) && !this.writersOf(kin.id).some(b => this.bornAfter({ birthDate }, b));
    },

    /**
     * 登録から消した親や祖先のうち、この個体と同じ鳥でありうるもの [{id, name, birds: その個体を祖先に持つ個体}, …]。コードの同じものが居れば、それだけ（同じ名前の、別の鳥には当てない）。
     * 性別は、どちらかが分からなければ問わない。2羽以上なら、どれかは利用者が決める（以前は最初の1羽を黙って選び、別の鳥の子を付けた）
     */
    goneBirds(bird) {
        const { ix, kin } = this._now(), all = kin.filter(k => !k.written && this._sexMay(k.sex, bird.sex) && this._maySame(ix, k, bird)), coded = all.filter(k => this._calls(bird.code, { name: k.code }));
        return (coded.length ? coded : all).map(k => ({ id: k.id, name: birdTag(k), birds: this.writersOf(k.id) }));
    },

    /**
     * 手で書いた祖先のうち、この個体の名前・コードと同じ文字のもの [{ text, ids, birds, sex }, …]。コードの違うものは別の鳥なので、1羽ずつに分ける。コードの同じものが居れば、それだけ（goneBirds と同じ）。
     * 2羽以上なら、どれかは利用者が決める。性別が決まるまでは、父の欄か母の欄かが決まらないので無し
     */
    handwrittenAncestors(bird) {
        const { sex } = bird;
        if (!GenoData.isSexed(sex)) return [];
        const { ix } = this._now(), all = [...new Set(this._callings(bird).flatMap(v => ix.called(sex, v)))].filter(k => this._maySame(ix, k, bird)), coded = all.filter(k => bird.code && nameKey(k.code) === nameKey(bird.code));
        const found = coded.length ? coded : all, codes = [...new Set(found.map(k => nameKey(k.code)).filter(Boolean))], groups = codes.length > 1 ? [...codes, ''].map(c => found.filter(k => nameKey(k.code) === c)) : [found];
        return groups.filter(g => g.length).map(g => ({ text: birdTag(g.find(k => k.code) || g[0]), ids: g.map(k => k.id), birds: [...new Map(g.flatMap(k => this.writersOf(k.id)).map(b => [b.id, b])).values()], sex }));
    },

    /** 「同じ鳥」と答えた祖先（goneBirds の { id } か、handwrittenAncestors の { ids }）の記録を、登録した個体の記録にまとめ、{ kept: 引き継いだ欄, lost: 使わなかったもの } を返す。保存はしない（登録と同じ1回の保存に入れる: 別々に保存すると、空きが足りないときに、登録だけ済んで血縁が切れる） */
    _applyLinks(ix, links, bird) {
        const lost = [];
        const all = (links || []).flatMap(({ id, ids = [id] }) => { const kept = ids.map(i => ix.get(i)).filter(k => k && !ix.isBird(k.id)).flatMap(k => this._join(ix, k, bird, lost) || []); return id ? kept : []; });
        return { kept: all, lost };
    },

    /** 消した個体の記録から引き継いだ欄と、同じ鳥の前の記録にあったのに使わないもの（前の記録 → いまの記録）を言う */
    tellKept(kept, lost) { Object.entries({ kept, unused: lost }).filter(([, items]) => items.length).forEach(([kind, items]) => this._emit('notice', uiText('note_' + kind, { items: items.join(GenoData.data().joins.any) }), noteWeight(kind))); },

    /** 登録済みの個体や、登録から消した個体に、「同じ鳥」と答えた祖先をまとめてつなぐ（読み込みのあと）。pairs は [個体の番号, links の1つ] */
    linkAncestors(pairs) {
        const data = this.load(), ix = this._index(data), told = [];
        pairs.forEach(([id, link]) => { const bird = ix.get(id); if (bird) told.push(this._applyLinks(ix, [link], bird)); });   // どこにも無くなった個体には、つながない
        return this.save(data, told);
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

        const { links, shown, apart, force, picks = {}, sire, dam, pedigree, ...given } = updates; updates = given;
        const old = this._index(data), oldSex = data.birds[index].sex, view = this._lineOf(data.birds[index], old);

        // コードを空にして保存したら、登録のときと同じく付け直す。自動で付けたコードの性別の文字（M・F・U）は、性別を直したら合わせる
        if (updates.sex !== undefined) updates = { ...updates, sex: this._sexSaid(updates.sex, data.birds[index], old) };
        const before = data.birds[index], coded = this._codeParts(before.code), sexNow = updates.sex ?? before.sex;
        if (updates.code === '') updates = { ...updates, code: this.generateCode(sexNow) };
        else if (coded && sexNow !== before.sex && (updates.code ?? before.code) === before.code && coded.prefix === this._CODE_PREFIX[this._currentMode] && coded.sex === this._sexCode(before.sex)) {
            const next = this._codeText({ ...coded, sex: this._sexCode(sexNow) });
            updates = { ...updates, code: data.birds.some(b => this._calls(next, { name: b.code })) ? this.generateCode(sexNow) : next };
        }

        const was = data.birds[index], now = data.birds[index] = this._shape({ ...was, ...updates });   // 更新日時は _stamp が付ける
        // 羽色か遺伝子型が変わったら、前の羽色に付いていた独自の名前は残さない
        if (updates.phenotype === undefined && this.viewKey(was) !== this.viewKey(now)) delete now.phenotype;

        const ix = this._index(data);
        if (sire !== undefined || dam !== undefined || pedigree) {
            const line = { ...(pedigree || view), ...(sire === undefined ? {} : { sire }), ...(dam === undefined ? {} : { dam }) }, idOf = v => (v && typeof v === 'object' ? v.id : v) || null;
            // 血統欄を渡されなければ、替わった親につながる祖先を外す。渡されたら（登録画面）、その値が利用者の入力
            this._write(ix, [{ bird: now, line: pedigree ? line : { ...this.dropReplacedParent({ ...line, sire: idOf(line.sire), dam: idOf(line.dam) }, view), sire: line.sire, dam: line.dam }, shown: shown || view, own: true, apart, force, picks }]);
        }
        if (now.sex !== oldSex) this._swapMovedParents(ix, id);
        const told = [this._applyLinks(ix, links, now)];

        return this.save(data, told) ? this.getBird(id) : null;
    },

    deleteBird(id) {
        const { data, kept } = this._without(id);
        return kept === null ? false : this.save(data, [], kept ? 'delete_full' : '');
    },
    /** その個体を外した登録 { data, kept: 登録していない祖先として残すか（居なければ null） } */
    _without(id) {
        const data = this.load();
        const index = data.birds.findIndex(b => b.id === id);
        if (index === -1) return { data, kept: null };
        // 誰かの祖先なら、登録していない祖先（kin）として残す: 名前・コード・遺伝子型・羽色・父母・近親の世代数。誰の祖先でもなければ、保存のときに外れる（_tidy）
        const bird = data.birds[index], kept = [...data.birds, ...data.kin].some(b => b.sire === id || b.dam === id);
        data.birds.splice(index, 1);
        if (kept) data.kin.push(this._kinShape(bird));
        return { data, kept };
    },

    /** 個体を1羽に決める書き方（「名前 (コード)」）の、いまの言語での見せ方。読むのも書くのも birdTag の形 */
    refForm() { return birdTag({ name: uiText('name'), code: uiText('code') }); },

    /** 検索で当てる欄（呼び名の項目 → その個体の言葉）。検索の欄の案内の文も、ここから作る */
    SEARCHED: { name: b => [b.name], code: b => [b.code], cert_phenotype: b => [...BirdDB._colourWords(b), getPhenotypeDisplay(b)] },

    searchBirds(criteria) {
        let birds = this.getAllBirds();
        if (criteria.sex) birds = birds.filter(b => b.sex === criteria.sex);
        if (criteria.lineage) birds = birds.filter(b => nameKey(b.lineage) === nameKey(criteria.lineage));
        if (criteria.query) {
            const q = nameKey(criteria.query), hit = v => nameKey(v).includes(q);
            birds = birds.filter(b => Object.values(this.SEARCHED).some(words => words(b).some(hit)));
        }
        return birds;
    },

    /** 検索で当てる羽色の名前: 独自の名前と、羽色の日本語・英語の名前（どの言語の画面でも、どちらでも探せる） */
    _colourWords(bird) {
        const def = GenoData.colour(bird.observed?.baseColor) || this.knownView(bird)?.name || {};
        return [bird.phenotype, ...GenoData.namesIn(def)].filter(Boolean);
    },

    /** 羽色と遺伝子型の記録が食い違うか（読みの答えの clash。まだ聞いていなければ、届いたら描き直す） */
    clashes(bird) { return !!this.view(bird, this._tellRead)?.clash; },

    /**
     * 個体の羽色の名前（いまの言語）。色のキーがあればその名前。定義に無い組み合わせは、
     * 記録に独自の名前（取り込んだファイルに書かれていたもの）があればそれ、無ければ遺伝子型から作った名前（前の版が保存した、作った名前も、いまの言語に替える）
     */
    phenotypeLabel(bird) {
        const stored = bird.phenotype || '';
        if (bird.observed?.baseColor || !bird.genotype) return this._nameOf(bird.observed) || stored;
        const view = this.view(bird, this._tellRead);
        return view?.name && (!stored || GenoData.namesIn(view.name).includes(stored)) ? this._nameOf({ baseColor: view.colour }, view.name) : stored;
    },

    /** 祖先の木（generations は本鳥を含む世代の数）。名前の分からない個体の先に祖先が居れば、間は {blank: true} にして先へ進む */
    getAncestors(id, generations) {
        const { ix } = this._now();
        const build = (b, sex, gen) => {
            if (!b || gen <= 0) return null;
            const parents = Object.fromEntries(GenoData.parents().map(side => [side, build(ix.get(b[side]), GenoData.sexAt(side), gen - 1)]));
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
    /** 登録のうち、この父とこの母の子 */
    childrenOf(sire, dam) { return this.getAllBirds().filter(b => b.pedigree.sire === sire && b.pedigree.dam === dam); },

    // ========================================
    // 循環参照検出
    // ========================================

    /** 親子の輪になる指定の知らせ */
    loopError(id, me, name = this._callOf(id)) { return { error: uiText(id === me ? 'loop_self' : 'loop_descendant', { name }) }; },
    /** 番号の個体の呼び名。家系図の、名前の無い個体は、位置の名前（内部の番号を画面に出さない） */
    _callOf(id) { return birdTag(this.known(id) || { id: String(id).startsWith(this.PLACE) ? this.positionName(id.slice(this.PLACE.length)) : id }); },

    /** その個体の性別は、その欄（父・母・祖先）に合わないか。性別の分からない個体と、性別の決まらない欄（子）は、合わないとは言わない。この問いは、どの画面もここに聞く */
    wrongSex(bird, field) { return !this._fits(bird, GenoData.sexAt(field)); },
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
                const bird = this.getBird(id), name = birdTag(this.known(id) || { name: id });
                if (Object.keys(pedigree).some(k => pedigree[k] === id && GenoData.isAbove(field, k)) && this.known(id)) out.push({ key: `repeat|${field}|${id}`, field, error: uiText('ancestor_repeat', { name }) });
                if (!bird) return;
                if (this.wrongSex(bird, field)) out.push({ key: `sex|${field}|${id}`, field, error: uiText('ancestor_sex', { name, role: this.positionName(field) }) });
                if (this.bornAfter(bird, { birthDate })) out.push({ key: `date|${field}|${id}|${birthDate}`, field, error: uiText('ancestor_younger', { name, date: bird.birthDate }) });
            });
            if (currentBirdId) this.descendantsOnRecord(currentBirdId).filter(c => this.bornAfter({ birthDate }, c)).forEach(c =>
                out.push({ key: `child|${c.id}|${birthDate}`, field: '', error: uiText('child_older', { name: birdTag(c), date: c.birthDate }) }));
            return out;
        });
    },

    /** 書き出せない理由（画面の文の名前）。書き出せれば ''。empty: 個体が居なくてもよいか */
    exportLock(empty) { const data = this.load(); return !data ? this.lockReason() || 'no_export_data' : empty || data.birds.length ? '' : 'no_export_data'; },
    /** 控えに入れられない家系図の理由。読めていれば '' */
    exportMapsLock() { if (this.isDemo()) return ''; this.savedFamilyMaps(); return this._locked.get(SAVED.MAPS) || ''; },

    /** 登録の控えのファイルにあってよい欄（exportJSON が書くもの） */
    get _FILE_KEYS() { return Object.keys(this._fileOf({ ...this._empty(), joined: {} }, [{}])); },
    /** 控えのファイルの形（formerly は、この登録の番号の、前の名前の控えなので出さない）: 登録と、どちらの登録か（mode）、名前を付けて保存した家系図（あれば） */
    _fileOf({ formerly, ...data }, maps) { return { ...data, mode: this._currentMode, ...(maps.length ? { familyMaps: maps } : {}) }; },
    /** 登録の控え。登録を読めないときは null（空の控えを、書き出せたように見せない） */
    exportJSON() {
        const data = this.load();
        if (!data) return null;
        // 名前を付けて保存した家系図も控えに入れる（別の端末へ移すときに置き去りにしない）
        // デモの書き出しには、自分の家系図を入れない。どちらの登録の控えか（mode）も書く: 読み込みが、別の登録へ混ぜる前に、画面の側が聞く
        const maps = this.isDemo() ? [] : this._emit('packing', this.savedFamilyMaps()).find(Boolean) || this.savedFamilyMaps();
        return JSON.stringify(this._fileOf(data, maps), null, 2);
    },

    /**
     * 登録のほかの保存（家系図の一覧・作業の控え）を読む口。何も無い・読めないときは empty()。readable は、読める部分だけを返す（まるごと読めなければ null）。
     * 読めない部分があれば、上書きする前に元の文字列を残し、broken で知らせる（壊れた一部で、残りまで開けなくしない）。読めなかった理由は lockReason（あるあいだは write も断る）
     */
    readSaved(key, readable, empty) {
        const raw = this._read(key);
        if (!raw) { this._readable(key); return empty(); }
        let saved = null, good = null;
        try { good = readable(saved = JSON.parse(raw)); } catch (e) { /* 解けない文字列: 下で残す */ }
        if (good && JSON.stringify(good) === JSON.stringify(saved)) { this._readable(key); return good; }
        this._keepBroken(key, raw);
        this._emit('broken');
        return good || empty();
    },

    /** 名前を付けて保存した家系図（読むのも書くのもここだけ） */
    savedFamilyMaps() { return this.readSaved(SAVED.MAPS, maps => (Array.isArray(maps) ? maps.filter(m => isRecord(m) && typeof m.name === 'string' && (!m.savedAt || this.readTime(m.savedAt))) : null), () => []); },

    /** 名前を付けて保存した家系図を書く。書けたら ''、書けなければ理由（write） */
    storeFamilyMaps(maps) { return this.write(SAVED.MAPS, maps); },
    /** 保存した家系図を1つずつ書き替える。替わらなければ何も書かない。書けたら ''、読めない・書けなければ理由 */
    rewriteFamilyMaps(change) {
        const maps = this.savedFamilyMaps(), next = maps.map(change);
        return !maps.length ? this.mapsLock() : JSON.stringify(next) === JSON.stringify(maps) ? '' : this.storeFamilyMaps(next);
    },
    /** 保存した家系図を読み書きできない理由。できれば '' */
    mapsLock() { return this.lockReason(SAVED.MAPS); },

    /** ファイルの、登録していない祖先（kin）のうち、読めるもの。使わなかった欄は notes に足す */
    _readKin(kin, notes, repeated = []) {
        const plain = v => (v === null || v === undefined || typeof v === 'object' ? null : String(v)), seen = new Set();
        return (Array.isArray(kin) ? kin : []).filter(k => this.isBird(k) && plain(k.id)).filter(k => { const twice = seen.has(plain(k.id)); if (twice) repeated.push(birdTag(k) || NONE.unknown); seen.add(plain(k.id)); return !twice; }).map(k => {   // 同じ番号の行は、個体と同じく、先のものだけ読んで知らせる
            const unused = [...this.readFields(k, [...this._KIN, ...this._KIN_RARE]), ...['written', 'blank'].filter(f => ![true, false, null, undefined].includes(k[f])).map(f => `${f}: ${brief(k[f])}`)];
            if (unused.length) notes.push(this.noteOf(k, 'ignored', unused));
            if ((k.observed || k.phenotype) && !k.genotype) k.genotype = {};   // 羽色だけの祖先も、遺伝子型の読みを通す
            const up = Object.fromEntries(GenoData.parents().map(side => [side, isRecord(k[side]) ? k[side].id : k[side]]));
            return this._kinShape({ ...k, ...up, written: k.written === true, blank: k.blank === true && k.written !== true });
        });
    },

    /** 表の、あってよい名前（allowed）に無い欄の名前。空の欄は数えない。ファイルのどの段も、知らない欄はここで見つけて知らせる */
    unusedOf(o, allowed, at = '') { return Object.keys(o || {}).filter(k => !allowed.includes(k) && !this._blank(o[k])).map(k => at + brief(k)); },
    _blank: v => v === null || v === undefined || v === '',

    /**
     * 外部のファイルに書かれた親1羽（番号か名前の文字・{ id, name, code }）を、番号の文字か、文字だけの { id, name, code } にする。登録の JSON の父・母・血統欄の全位置と、kin の父母が通る。
     * 読めない所は unused に足す
     */
    _readParent(said, at, unused) {
        if (this._blank(said)) return null;
        const word = (v, k) => { if (this._blank(v)) return ''; if (['string', 'number'].includes(typeof v)) return String(v).trim(); unused.push(`${k}: ${brief(v)}`); return ''; };
        if (!isRecord(said)) return word(said, at) || null;
        unused.push(...this.unusedOf(said, this._PARENT_KEYS, at + '.'));
        const read = Object.fromEntries(this._PARENT_KEYS.map(k => [k, word(said[k], `${at}.${k}`)]));
        return Object.values(read).some(Boolean) ? { ...read, id: read.id || null } : null;
    },
    _PARENT_KEYS: ['id', 'name', 'code'],

    /** 日時の文字を、アプリが書く形（ISO）にそろえる（版の新旧は文字の順で比べる）。読めなければ空 */
    readTime: value => (typeof value === 'string' && !Number.isNaN(Date.parse(value)) ? new Date(value).toISOString() : ''),

    /** 記録の文字の欄（番号のほか）。記録の形から決まる。phenotype は、羽色の一覧に無い独自の色名（決まった場所の無い欄） */
    get _WORDS() { return [...Object.keys(this._RECORD).filter(k => k !== 'id' && this._RECORD[k] === ''), 'phenotype']; },

    /** 1羽の記録として読める形か。登録のファイル・登録していない祖先・家系図のどれでも、ここで見る */
    isBird(b) {
        const isPlain = v => v === null || typeof v !== 'object';
        return isRecord(b) && (this._blank(b.genotype) || isRecord(b.genotype)) && (this._blank(b.observed) || (isRecord(b.observed) && Object.values(b.observed).every(isPlain)))
            && isPlain(b.sex) && this._WORDS.every(k => isPlain(b[k]));
    },

    /**
     * 外部のファイルの1羽の欄（遺伝子型と羽色のほか）を、記録の形にそろえる。登録のファイル・登録していない祖先・家系図の個体が、みなここを通る。
     * keys はあってよい欄、seat は家系図の位置で決まる性別（無ければ空）。使わなかった欄（と値）の一覧を返す
     */
    readFields(b, keys, seat = '') {
        ['id', ...this._WORDS].forEach(k => { if (['number', 'boolean'].includes(typeof b[k])) b[k] = String(b[k]); });   // 数字の名前は検索で落ちる。数字の ID は、画面から渡る ID と一致しない
        ['id', ...this._WORDS].forEach(k => { if (typeof b[k] === 'string') b[k] = k in this._RECORD ? writtenText(b[k]) : plainText(b[k]); });   // 羽色の名前は、全角・半角の違いも除く。前後の空白だけが違う名前・系統を、別のものにしない（登録画面・表と同じ）
        if (b.observed && b.observed.baseColor) b.observed.baseColor = plainText(b.observed.baseColor);   // どの羽色かは、サーバーが読む（表の羽色の欄と同じ）
        const unused = this._unusedFields(b, keys), sex = this._sexWord(b.sex);
        if (sex === null) unused.push(`sex: ${brief(b.sex)}`);
        b.sex = sex;
        if (seat && GenoData.isSexed(b.sex) && b.sex !== seat) unused.push(`sex: ${b.sex}`);
        b.sex = seat || b.sex || this._RECORD.sex;
        GenoData.parents().filter(side => keys.includes(side)).forEach(side => { b[side] = this._readParent(b[side], side, unused); });
        if (isRecord(b.pedigree)) Object.keys(this.createEmptyPedigree()).forEach(k => { b.pedigree[k] = this._readParent(b.pedigree[k], `pedigree.${k}`, unused); });
        // 父・母の欄と血統欄が、別の親を言っている: 血統欄のほうを使い、使わなかったほうを知らせる（読む所ごとに、勝つほうが違っていた）
        GenoData.parents().filter(side => b[side] && b.pedigree?.[side]).forEach(side => {
            const [own, line] = [b[side], b.pedigree[side]].map(v => (isRecord(v) ? v : { id: v })), text = v => v.id || v.name || v.code;
            if (text(own) === text(line) || this._calls(text(line), own) || this._calls(text(own), line)) return;
            unused.push(`${side}: ${brief(text(own))}`); b[side] = null;
        });
        if (!this._blank(b.updatedAt) && !(b.updatedAt = this.readTime(b.updatedAt))) unused.push('updatedAt');
        return unused;
    },
    /** 取り込みの知らせの1件 { id（だれの話か）, kind（文は辞書の note_〈kind〉）, text }。取り込みのどの口も、この形で返す。文にするのは importNotes */
    noteOf: (b, kind, words = []) => ({ id: b.id, kind, text: noted(b.blank ? NONE.unknown : birdTag(b) || NONE.unknown, listed(words)) }),
    /** 消した個体の記録と1つにしたことの知らせ（登録画面の tellKept と同じ中身）を、取り込みの知らせに足す口 */
    _noteKept(notes) { return (b, kept, lost) => { if (kept.length) notes.push(this.noteOf(b, 'kept', kept)); if (lost.length) notes.push(this.noteOf(b, 'unused', lost)); }; },
    /** サーバーが使わなかった、羽色の側の申告（refused。符号 → 書いてあった値）の知らせ */
    _refusedNotes(b, refused) { return Object.entries(refused || {}).map(([code, value]) => this.noteOf(b, code, [value])); },
    /** 外部のファイルの生年月日を読んで、記録の形にそろえる。読めない日・今日より後の日は notes に足す */
    _readBirth(b, notes) {
        const born = this.parseDate(b.birthDate);
        if (b.birthDate && !born) notes.push(this.noteOf(b, 'birth', [brief(b.birthDate)]));
        if (this._isLater(born)) notes.push(this.noteOf(b, 'later'));
        if (b.birthDate) b.birthDate = born;
    },

    /**
     * 外部のファイルの個体の遺伝子型と羽色を、サーバー（BirdRecord::import）で読んで入れる。
     * 答えは知らせの一覧（noteOf）
     */
    async readGenes(birds) {
        const answers = await this._askRecords(birds.map(bird => ({ do: 'import', bird: this._asWritten(bird) }))), notes = [];
        birds.forEach((bird, i) => {
            this._take(bird, answers[i]);
            if (answers[i].clash) notes.push(this.noteOf(bird, 'clashing'));
            if (answers[i].unreadable.length) notes.push(this.noteOf(bird, 'unreadable', answers[i].unreadable));
            if (answers[i].ignored.length) notes.push(this.noteOf(bird, 'ignored', answers[i].ignored));
            notes.push(...this._refusedNotes(bird, answers[i].refused));
        });
        return notes;
    },

    /** ファイルの個体にあってよい欄: 記録の欄だけ */
    get RECORD_KEYS() { return [...Object.keys(this._RECORD), ...Object.keys(this._RARE)]; },

    /**
     * 取り込む個体の、読み取れずに使わない欄（欄の名前や値の書き誤り）。黙って捨てると、血縁や「もう居ない」の印が消えたまま計算に使われる。
     * 状態の大文字・小文字と、数字で書いた世代数は、ここでそろえて使う
     */
    _unusedFields(b, keys) {
        const filled = v => !this._blank(v), out = this.unusedOf(b, keys);
        if (filled(b.pedigree)) {
            if (typeof b.pedigree !== 'object' || Array.isArray(b.pedigree)) { out.push('pedigree'); delete b.pedigree; }
            else out.push(...this.unusedOf(b.pedigree, Object.keys(this.createEmptyPedigree()), 'pedigree.'));
        }
        if (b.observed) {
            if (typeof b.observed.eyeColor === 'string') b.observed.eyeColor = nameKey(b.observed.eyeColor);
            if (filled(b.observed.darkness)) {
                const read = this._darknessWord(b.observed.darkness);
                if (read === null) { out.push(`darkness: ${brief(b.observed.darkness)}`); delete b.observed.darkness; } else b.observed.darkness = read;
            }
        }
        if (filled(b.status)) {
            const status = nameKey(brief(b.status));
            if (this.isAway({ status })) b.status = status; else out.push(`status: ${brief(b.status)}`);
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
     * 番号の書いてない個体 mine が、登録のどの個体のことか { mine の1羽 → 登録の1羽 }（居なければ入らない）。コードがあれば名前・コード・性別、無ければコードのほかの全部の欄（コードは登録のときに付く）と、書いてある父母で見る。
     * 登録の1羽は、2度は当てない: 同じ中身の兄弟3羽のうち、登録に居るのが1羽なら、足りない2羽を足す。taken は、ファイルの番号のある個体が、もう使っている番号。
     * 父母が食い違えば別の鳥。父母の合う組を先に決める（ファイルの並び順で、相手を替えない）。性別は、記録に書いてあるものと、親の欄から読んだもの（表の画面に出ている）のどちらでもよい。more は、ほかに比べる値
     */
    _twins(mine, taken, more, named = id => this.known(id)) {
        const shown = { code: () => '', colour: b => b.observed?.baseColor }, face = (b, coded, sex) => JSON.stringify((coded ? [b.name, sex, b.code] : [...Object.keys(CSV_WORDS.fields).map(k => (k === 'sex' ? sex : (shown[k] || (x => x[k]))(b))), more(b)]).map(nameKey));   // 同じ文字かは、名前と同じ読み方で見る
        const faces = new Map(), out = new Map(), used = new Set(taken);
        this.getAllBirds().filter(b => !used.has(b.id)).forEach(b => [true, false].forEach(coded => new Set([this.recordedSex(b), b.sex]).forEach(sex => { const f = face(b, coded, sex); faces.set(f, [...(faces.get(f) || []), b]); })));
        // 親の名前を、あとで直した・登録の個体につないだなら、前の名前も同じ親の呼び名（formerly）
        const { formerly = [] } = this._now().data, past = id => formerly.filter(t => this.idNow(t.id) === id).flatMap(t => this._callings(t));
        const calls = b => GenoData.parents().map(side => { const up = b[side] || b.pedigree?.[side], id = up && typeof up === 'object' ? up.id : up, bird = typeof up === 'object' ? up : named(id); return [id, ...(bird ? this._callings(bird) : []), ...(id ? past(id) : [])].filter(Boolean).map(nameKey); });
        const fits = [(x, y) => !x.length === !y.length && (!x.length || x.some(v => y.includes(v))), (x, y) => !x.length || !y.length || x.some(v => y.includes(v))];   // 父母が同じ・食い違わない
        fits.forEach(fit => mine.filter(b => !out.has(b)).forEach(b => {
            const ups = calls(b), hit = (faces.get(face(b, !!b.code, b.sex)) || []).find(x => !used.has(x.id) && calls(x).every((y, i) => fit(ups[i], y)));
            if (hit) { used.add(hit.id); out.set(b, hit); }
        }));
        return out;
    },

    /**
     * JSON の個体を足す。登録済みで中身の違う個体は、数と版（versions: 番号 → 聞いたときの updatedAt）を返すだけで替えない。
     * mode 'update' は、利用者に聞いた個体（agreed = 前の答えの versions）だけを替える。聞いたあとに別の窓で直されたものは替えずに、もう一度 changed に数える
     */
    async importJSON(jsonString, mode = 'merge', agreed = {}, names) {
        const copy = data => JSON.parse(JSON.stringify(data));
        try {
            const imported = JSON.parse(jsonString);
            if (!imported || !imported.birds || !Array.isArray(imported.birds)) {
                return { success: false, error: uiText('import_invalid') };
            }
            // 個体の記録として読めないものがあれば、何番目かを知らせて1羽も足さない（以前はプログラムの英語のエラーが出た）
            const bad = imported.birds.findIndex(b => !this.isBird(b));
            if (bad >= 0) return { success: false, error: `${uiText('import_invalid')} (birds #${bad + 1})` };
            // ID は文字列にそろえる（数字のままだと、画面から渡る ID と一致せず、編集も削除もできない）。同じファイルの中の重複は、先のものだけ読む
            const inFile = new Set(), unnumbered = new Set();   // unnumbered: 番号の書いてない個体に、ここで付けた番号
            const repeated = [], notes = [];
            const counted = new Set();   // 近親の世代数の書いてある（読めた）個体
            const strange = this.unusedOf(imported, this._FILE_KEYS);
            if (strange.length && mode !== 'update') notes.push({ id: null, kind: 'ignored', text: listed(strange) });
            imported.birds = imported.birds.filter(b => {
                const unused = this.readFields(b, this.RECORD_KEYS);
                if (!String(b.id ?? '')) { b.id = this._generateId(); unnumbered.add(b.id); }
                if (unused.length) notes.push(this.noteOf(b, 'ignored', unused));
                if (!b.name) { if (mode !== 'update') notes.push({ ...this.noteOf(b, 'nameless'), id: null }); return false; }   // 名前は、登録画面・表と同じに、必ず要る
                if (inFile.has(b.id)) { repeated.push(birdTag(b)); return false; }
                inFile.add(b.id);
                if (Number.isInteger(b.inbreedingGen)) counted.add(b.id);
                this._readBirth(b, notes);
                return true;
            }).map(b => this._shape(b));
            const same = repeated.length, left = this._readKin(imported.kin, notes, repeated), lost = (Array.isArray(imported.kin) ? imported.kin.length : imported.kin ? 1 : 0) - left.length - (repeated.length - same);
            if (lost && mode !== 'update') notes.push({ id: null, kind: 'ignored', text: `kin × ${lost}` });
            const twice = new Set(this._toNow(imported.birds, left));
            repeated.push(...[...twice].map(birdTag)); imported.birds = imported.birds.filter(b => !twice.has(b));
            // 文字だけで書いた祖先（番号が無い）が、ファイルのほかの欄・もうある手で書いた祖先と同じ名前: 同じ鳥かは、文字からは決めない。答え names が無ければ、何も足さずに、聞くものを返す
            const lone = (() => { const now = this.load() || this._empty(), had = new Set([...now.birds, ...(now.kin || [])].map(b => b.id)), all = { birds: [...now.birds, ...imported.birds.filter(b => !had.has(b.id))], kin: [...(now.kin || []), ...left.filter(k => !had.has(k.id))] };
                return { ix: this._index(all), says: [...imported.birds.map(b => ({ line: this._takeLine(copy(b)) })), ...left.map(k => ({ line: { sire: k.sire, dam: k.dam } }))] }; })(), texts = this._namesAsk(lone.ix, lone.says, names);
            if (texts.file.length || texts.hands.length) return { success: true, ask: texts, count: 0, notes: [] };
            names = { file: !!names?.file, made: { ...names?.made }, tied: names?.tied || (names?.hands ? Object.fromEntries(this._namesTies(lone.ix, lone.says, names).map(n => [n.at, n.hands[0].id])) : {}) };
            const inFileNow = new Set(imported.birds.map(b => b.id)), known = (this.load()?.birds || []).filter(b => unnumbered.size || inFileNow.has(b.id)).map(b => this._shape(copy(b)));   // 登録の側も、同じ読み方を通してから比べる
            const { answer, failed } = await this._askInMode(() => Promise.all([this.readGenes([...imported.birds, ...left.filter(k => k.genotype)]), this.readGenes(known)]));   // 消した個体の遺伝子型も、同じ読み方を通す
            if (failed) return failed;
            const said = answer[0], before = new Map(known.map(b => [b.id, b]));
            const inside = new Map([...left, ...imported.birds].map(b => [b.id, b])), fresh = imported.birds.filter(b => unnumbered.has(b.id));   // 番号の書いてない個体: 同じ個体が登録に居れば、その番号（表の取り込みと同じ見分け方。以前は読むたびに、もう1羽ずつ足した）
            const twins = this._twins(fresh, imported.birds.filter(b => !unnumbered.has(b.id)).map(b => b.id), b => JSON.stringify(this.knownLoci(b)), id => inside.get(id) || this.known(id));
            fresh.forEach(b => { const was = b.id, twin = twins.get(b); if (twin) { b.id = twin.id; if (counted.has(was)) counted.add(twin.id); said.forEach(n => { if (n.id === was) n.id = twin.id; }); } });
            notes.push(...said);
            // 答えを待ったあとの登録と比べる（待つ間に、別の窓が直した・足した個体も、違いに数える）
            const ids = new Set(imported.birds.map(b => b.id)), currentData = this.load() || this._empty(), registered = new Map(currentData.birds.filter(b => ids.has(b.id)).map(b => { const read = before.get(b.id); return [b.id, read && this.versionOf(read) === this.versionOf(b) ? read : this._shape(copy(b))]; }));
            imported.birds.forEach(b => { b.code = b.code || registered.get(b.id)?.code || ''; });   // コードの書いてない個体は、登録で付けたコードのまま（違いに数えない）

            const theirs = { birds: imported.birds.map(b => ({ ...b })), kin: left.map(k => ({ ...k })) }, tidied = this._tidy(theirs, undefined, undefined, { file: names.file });   // ファイルだけで組み立てた登録。いまの登録と比べる
            const named = (ix, bird) => ({ ...(bird.blank && ix.get(this._below(ix, bird.id)[0]) || bird), id: bird.id }), about = (ix, bird, ...said) => this.noteOf(named(ix, bird), ...said);   // 名前の分からない祖先のことは、その祖先を持つ個体の名前で言う
            // 名前の分からない祖先の親の欄の名前: 知らせは、その祖先を持つ個体の名前で言うので、その個体から見た位置で言う（以前は「父」と言い、個体の父の欄を指した）
            const fieldName = (ix, bird, field) => {
                const line = bird.blank ? this._placesOf(ix, this._below(ix, bird.id)[0]) : {}, at = Object.keys(line).find(k => line[k] === bird.id);
                return bird.blank && !at ? NONE.unknown : this.positionName(GenoData.placeSteps(field).reduce((place, side) => GenoData.upPlace(place, side), at || ''));
            };
            const tellLoops = (list, data) => { const ix = this._index(data); list.forEach(x => notes.push(about(ix, x.bird, 'loop'))); };
            const familyMaps = imported.familyMaps;
            if (mode !== 'update') [[SAVED.MAPS, familyMaps, Array.isArray], ['joined', imported.joined, isRecord], ['settings', imported.settings, isRecord], ['settings.lastNumber', isRecord(imported.settings) && imported.settings.lastNumber || null, isRecord], ['mode', imported.mode, v => this.isMode(v)], ...Object.entries(isRecord(imported.settings?.lastNumber) ? imported.settings.lastNumber : {}).map(([head, n]) => [`settings.lastNumber.${brief(head)}`, n, v => !!this._codeParts(this._codeText({ head, sex: this._sexCode(), n: v }))])].filter(([, v, fits]) => !this._blank(v) && !fits(v)).forEach(([k, v]) => notes.push({ id: null, kind: 'ignored', text: `${k}: ${brief(v)}` }));
            delete imported.familyMaps;
            const joins = Object.entries(isRecord(imported.joined) ? imported.joined : {}), sound = ([, id]) => typeof id === 'string';
            if (mode !== 'update' && !joins.every(sound)) notes.push({ id: null, kind: 'ignored', text: listed(joins.filter(x => !sound(x)).map(([k]) => `joined.${brief(k)}`)) });
            const existingIds = new Set(currentData.birds.map(b => b.id));
            const updating = mode === 'update', newBirds = updating ? [] : imported.birds.filter(b => !existingIds.has(b.id));
            const incoming = new Map(imported.birds.filter(b => existingIds.has(b.id)).map(b => [b.id, b])), file = this._index(theirs), old = new Map(currentData.birds.map(b => [b.id, b])), version = id => this.versionOf(old.get(id));
            /**
             * ファイルの記録を data に入れる（取り込みの、ただ1つの入れ方）。added: 足す個体。swap: 中身をファイルのものに替える個体の番号。lines: 祖先をファイルのとおりに書き直す個体の番号
             * lines の個体だけが使っていた祖先（登録に居ないもの）の親は、ファイルの側の記録から書き直す（残すと、置き換える前の祖先が、別の個体の親になる）。名前の分かる祖先は、ファイルにも居るときだけ
             */
            const takeIn = (data, added, swap, lines, tell = () => {}, keep = false) => {
                const ours = this._index(data), young = this._young(ours), stale = new Set(data.kin.filter(k => this._below(ours, k.id, young).every(id => lines.has(id)))), seen = new Set([...lines].filter(id => ours.isBird(id)).flatMap(id => Object.values(this._lineOf(ours.get(id), ours)))), cut = [],
                    clear = k => { if (stale.has(k)) GenoData.parents().forEach(side => { const up = ours.get(k[side]); if (up && !up.blank && !seen.has(up.id)) cut.push({ k, side, up }); k[side] = null; }); };   // cut: 血統欄に出ていない（聞いたときに見えなかった）祖先
                data.kin.filter(k => k.blank).forEach(clear);
                data.birds = [...data.birds.map(b => (swap.has(b.id) ? { ...incoming.get(b.id) } : b)), ...added];
                const says = data.birds.filter(b => lines.has(b.id) || added.includes(b)).map(bird => ({ bird, line: this._takeLine(swap.has(bird.id) || added.includes(bird) ? bird : { ...incoming.get(bird.id) }), own: true, over: lines.has(bird.id) && lines }));
                const above = this._above(file, says.map(x => x.bird.id)), swapped = this._above(file, [...lines]), ix = this._index(data), alias = new Map(), kin = left.filter(k => above.has(k.id));   // 足した・置き換えた個体の祖先を書く。ファイルの kin のうち、その祖先にあたるものも
                kin.forEach(k => {
                    const alone = { ...k, sire: null, dam: null }, twin = k.written && ix.get(k.id)?.written && ix.get(k.id), alike = twin && nameKey(twin.name) === nameKey(k.name) && [twin.code, k.code].some((c, n, both) => !nameKey(c) || nameKey(c) === nameKey(both[1 - n])), renames = twin && !alike && swapped.has(k.id), same = twin && (!renames || stale.has(twin)) && twin, had = !k.written && ix.get(k.id), mine = same || (k.written ? ix.add(ix.get(k.id) ? { ...alone, id: this._kinId() } : alone) : had || ix.add(alone));   // same: この登録が書き出した、手で書いた祖先（番号が同じ）。書き出したあとで名前を直した記録も、同じ1羽（コードは、どちらかに無ければ、同じ名前のうち）。違う名前で呼んでいるのが、置き換える個体（renames）のときだけ、控えの名前が勝つ: その祖先の子孫がみな置き換わるなら、同じ番号のまま名前を控えに戻し、置き換えない子孫が居れば、控えの名前の別の1羽。ファイルの手で書いた祖先は、番号で見分ける: 登録に無い番号は、その番号の新しい1羽（同じ名前の祖先が居ても、つながない）
                    if (same && renames) { this._formerly(ix, same); Object.assign(same, { name: k.name, code: k.code || '' }); ix.relearn(); } else if (same && !same.code && k.code) { same.code = k.code; ix.relearn(); }
                    if (had && !ix.isBird(k.id)) { const lost = []; tell(mine, this._fill(ix, mine, alone, lost), lost); }   // もう居る祖先: 空いている欄だけを埋める（読む順番で、記録が変わらない）
                    clear(mine);
                    alias.set(k.id, mine.id);
                    says.push({ bird: mine, line: { sire: k.sire, dam: k.dam }, over: lines.size > 0 && lines });
                });
                const here = v => (v && typeof v === 'object' ? { ...v, id: alias.get(v.id) || v.id } : alias.get(v) || v);
                says.forEach(x => { x.line = Object.fromEntries(Object.entries(x.line).map(([k, v]) => [k, here(v)])); });
                const wrote = this._write(ix, this._namePicks(ix, says, names));
                if (keep) wrote.named.forEach(n => { if (typeof n.pick === 'string' && n.pick.startsWith(this.PICK_NEW)) names.made[n.pick] = n.id; });   // 同じファイルの続きの取り込み（置き換え）で、同じ文字を同じ1羽にする
                swap.forEach(id => { if (old.get(id).sex !== incoming.get(id).sex) this._swapMovedParents(ix, id); });
                cut.filter(({ k, side, up }) => ix.get(k.id) === k && k[side] !== up.id).forEach(({ k, side, up }) => { const now = ix.get(k[side]); tell(named(ix, k), [], [labelled(fieldName(ix, k, side), `${birdTag(up)} → ${now && !now.blank ? birdTag(now) : NONE.unknown}`)]); });
                return { ...wrote, taken: kin.flatMap(k => [k.id, alias.get(k.id)]) };
            };
            // 登録済みの個体のうち、ファイルの中身に替えたら変わるもの: 替えるのと同じことを写しでしてみて、中身か血統の変わる個体を数える（どちらでも同じ登録の個体なら、その先は、その個体の記録の違い）
            const bare = bird => this._content(bird, [...GenoData.parents(), 'pedigree']);
            const wouldChange = (data, tell = () => {}) => {
                this._tidy(data, undefined, counted);   // 足したばかりの個体は、同じ番号の祖先の記録がまだ残っている。保存したあとと同じ形にしてから、比べる
                const [now, then] = [data, copy(data)]; const did = takeIn(then, [], new Set(incoming.keys()), new Set(incoming.keys())); tell([...did.unused, ...did.loops]);
                const [a, b] = [now, then].map(d => { this._tidy(d); return this._index(d); }), called = (ix, id) => { const x = ix.get(id); return x && x.written ? JSON.stringify([x.sex, nameKey(x.name), nameKey(x.code)]) : id; };
                return [...incoming.keys()].filter(id => {
                    if (!registered.has(id)) return false;
                    // 名前の分からない祖先（片づけたあとも残るもの: ほかの子か、その上の祖先が分かっている）も、居るか居ないかが違えば、血統の違い
                    // （以前は、名前の分かる祖先だけを比べ、「X と Y の父は同じ1羽」と書いた控えを読み戻しても、登録済みの X の父は空のままで、聞きもしなかった）
                    const nameless = ix => { const line = this._placesOf(ix, ix.get(id)); return k => !!line[k] && !!ix.get(line[k]).blank; }, [gapA, gapB] = [a, b].map(nameless);
                    const [mine, said] = [a, b].map(ix => this._lineOf(ix.get(id), ix)), same = k => called(a, mine[k]) === called(b, said[k]) && gapA(k) === gapB(k);
                    return bare(newBirds.some(x => x.id === id) ? a.get(id) : registered.get(id)) !== bare(file.get(id))   /* 足した個体は、消す前の記録で空いた欄を埋めたあとの中身 */
                        || Object.keys(mine).some(k => !same(k) && !GenoData.ancestors().some(up => GenoData.isAbove(k, up) && mine[up] && a.isBird(mine[up]) && same(up)));
                });
            };
            const differ = updating ? wouldChange(copy(currentData)) : [], swap = new Set(differ.filter(id => id in agreed && agreed[id] === version(id))), stay = new Set(differ.filter(id => !swap.has(id)));   // stay: 違うが、聞いていないか、聞いたあとに直された個体。祖先も替えない
            this._countNumbers(currentData, imported.birds);   // ファイルに書いてあるコードの番号は、コードの無い個体に付けない
            const added = newBirds.map(b => { const bird = this._newRecord(b, b.id, currentData); this._countNumbers(currentData, [bird]); return bird; });
            const wrote = takeIn(currentData, added, swap, new Set(swap.size ? [...incoming.keys()].filter(id => !stay.has(id)) : []), this._noteKept(notes), true);
            const existing = incoming.size;
            newBirds.forEach((b, i) => { file.get(b.id).code ||= added[i].code; [[incoming, b], [registered, file.get(b.id)], [old, added[i]]].forEach(([m, x]) => m.set(b.id, x)); });   // 足した個体も、登録に居る別の個体の記録で祖先がファイルと違ってくれば、聞く
            let never = [];   // 替えると答えても入らない祖先（登録の別の個体が、同じ祖先の親を別に書いている・輪になる）
            const open = updating ? [...stay].filter(id => id in agreed) : wouldChange(copy(currentData), unused => { never = unused; }), newer = open.filter(id => version(id) > this.versionOf(incoming.get(id)));
            tellLoops(tidied.loops, theirs); tellLoops(wrote.loops, currentData);   // 知らせの呼び名は、付けたコードを添えて言う
            const after = this._index(currentData);
            // 登録から消した個体の記録は替えないので、ファイルと違う・ファイルにだけある内容は、使わなかったと知らせる
            if (!updating) left.filter(k => !k.written && !k.blank && !wrote.taken.includes(k.id)).forEach(k => {
                const had = after.get(k.id), lost = [];
                if (!had || after.isBird(k.id)) return;
                ['name', 'code'].forEach(key => { if (k[key] && nameKey(k[key]) !== nameKey(had[key])) lost.push(labelled(uiText(key), `${k[key]} → ${had[key] || NONE.unknown}`)); });
                if (GenoData.isSexed(k.sex) && k.sex !== had.sex) lost.push(labelled(uiText('sex'), `${uiText(k.sex)} → ${uiText(had.sex)}`));
                lost.push(...this._fill(after, copy(had), { ...k, sire: null, dam: null }, lost));
                if (lost.length) notes.push({ ...this.noteOf(had, 'unused', lost), id: null });
            });
            const nameAt = b => (b.blank ? NONE.unknown : birdTag(b));   // 名前の分からない祖先の番号は、画面に出さない
            const unusedNote = x => about(after, x.bird, 'ignored', [labelled(fieldName(after, x.bird, x.field), nameAt(after.get(x.id) || file.get(x.id) || { id: x.id, name: x.name || '' }))]);
            const young = this._young(after), asked = x => [x.bird.id, ...this._below(after, x.bird.id, young)].some(id => open.includes(id));   // これから聞く個体のことは、答えが決まるまで言わない
            notes.push(...wrote.unused.filter(x => !asked(x)).map(unusedNote), ...never.filter(x => !added.some(b => b.id === x.bird.id) && !asked(x)).map(x => ({ ...unusedNote(x), id: null })));
            if (joins.length) currentData.joined = { ...Object.fromEntries(joins.filter(sound)), ...currentData.joined };   // 控えの家系図は、まとめる前の番号で書いてあることがある
            // 控えで使ったコードの番号も使用済みにする（消した個体のコードを、別の個体に付け直さない）
            if (!updating) this._countNumbers(currentData, [], imported.settings?.lastNumber);
            const takesMaps = !updating && this._hears('maps').length;
            if (!updating && !takesMaps) return { success: false, error: uiText('calc_failed') };   // 控えの家系図を受ける側が読めていない: 登録を書く前に断る
            const no = this._put(this.STORAGE_KEY, currentData, this._noteKept(notes), counted);
            if (no) return { success: false, error: uiText(no) };
            // 控えの家系図は、家系図を受け持つ側が読んで足す。知らせは、登録の個体と同じ一覧に入れる
            // 登録はもう書いてあるので、ここから先の失敗は、足せなかった家系図として知らせる
            let maps = {};
            if (takesMaps) try { maps = Object.assign({}, ...await Promise.all(this._emit('maps', familyMaps))); }
            catch (e) { console.error('importJSON (maps):', e); maps = { mapsFailed: Array.isArray(familyMaps) ? familyMaps.length : 1, mapsReason: askFailure(e) }; }
            // 知らせるのは、実際に書いた個体の分だけ（置き換えを断った個体は、登録のまま変わっていない）
            const written = new Set([...newBirds.map(b => b.id), ...swap, ...wrote.taken]), told = [...notes.filter(n => n.id === null || written.has(n.id)), ...(maps.notes || [])];
            return { success: true, count: newBirds.length, touched: [...newBirds.map(b => b.id), ...swap], ...maps, notes: told, mode, existing, replaced: swap.size, names, changed: open.length, versions: Object.fromEntries(open.map(id => [id, version(id)])),
                changedNames: open.map(id => birdTag(old.get(id))), newer: newer.length, repeated };
        } catch (e) {
            // 読めない理由は、利用者に分かる文で返す（プログラムの英語は出さない）
            console.warn('importJSON:', e);
            return { success: false, error: uiText('import_invalid') };
        }
    },

    /** CSV を行と欄に分けた [行の一覧, 閉じていない引用符の始まった行の番号（無ければ 0）]。引用符・欄の中の改行・BOM・区切り（, ; タブ。Excel は地域で変わる）を読む */
    _parseCSV(text) {
        const src = String(text).replace(/^\uFEFF/, ''), head = src.split(/[\r\n]/, 1)[0];
        const sep = [',', ';', '\t'].sort((a, b) => head.split(b).length - head.split(a).length)[0];
        const rows = [[]];
        let cell = '', quoted = false, opened = 0;
        for (let i = 0; i < src.length; i++) {
            const c = src[i];
            if (quoted) {
                if (c === '"' && src[i + 1] === '"') { cell += '"'; i++; }
                else if (c === '"') quoted = false;
                else cell += c;
            } else if (c === '"' && cell === '') { quoted = true; opened = rows.length; }
            else if (c === sep) { rows[rows.length - 1].push(cell); cell = ''; }
            else if (c === '\n' || c === '\r') {
                if (c === '\r' && src[i + 1] === '\n') i++;
                rows[rows.length - 1].push(cell); cell = ''; rows.push([]);
            } else cell += c;
        }
        rows[rows.length - 1].push(cell);
        return [rows, quoted ? opened : 0];
    },

    /** 見出しの行 → 欄の名前（知らない見出しは null） */
    _csvColumns(heads) {
        const known = new Map(Object.entries(CSV_WORDS.columns).reverse().map(([label, field]) => [nameKey(label), field]));
        return heads.map(h => known.get(nameKey(h)) || null);
    },

    /** CSV の本文に、最初に出てくる名前 */
    nameInCSV(text) { const [rows] = this._parseCSV(text), at = this._csvColumns(rows[0]).indexOf('name'); return (rows[1] || [])[at < 0 ? 0 : at]; },
    /** ファイルが、どちらの登録の控えか { mode（書いてなければ ''）, birds: 個体の数, maps: 家系図の数 }。読めない JSON は、個体の無い控えとして返す（理由は importJSON が言う） */
    backupOf(text, isCSV) {
        const known = mode => (this.isMode(mode) ? mode : '');
        if (isCSV) { const [rows] = this._parseCSV(text), at = this._csvColumns(rows[0]).indexOf('mode'); return { mode: known(rows[1]?.[at]), birds: rows.length - 1, maps: 0 }; }
        let copy = null;
        try { copy = JSON.parse(text); } catch (e) { /* 読めないことは、importJSON が知らせる */ }
        const count = list => (Array.isArray(list) ? list.length : 0);
        return { mode: known(copy?.mode), birds: count(copy?.birds), maps: count(copy?.familyMaps) };
    },

    /**
     * CSV の個体を足す（見本の CSV と、同じ言語で書き出した CSV を読む）。遺伝子型の欄は無いので、全座位を「不明」として記録する。
     * 登録済みの ID の行は足さない。名前・性別・羽色のどれかが読めない行は足さずに、行の番号を返す
     */
    async importCSV(text) {
        const [rows, open] = this._parseCSV(text);
        if (open) return { success: false, error: uiText('import_quote_open', { row: open }) };   // 後ろの個体が1つの欄に入っていて、どこまでが欄か分からない
        // 見出しの言葉の表は CSV_WORDS（page_data.php。全言語のものを読む。先に書いてあるものを優先）。名前と同じ読み方（nameKey）で照らす: 全角・半角カナ・絵文字の印（♂️）・空白の違いで、行を落とさない
        const own = (table, k) => (Object.prototype.hasOwnProperty.call(table, k) ? table[k] : undefined);   // 表の値が「constructor」などでも、組み込みの名前に当てない
        const columns = this._csvColumns(rows[0]);
        const ignoredColumns = rows[0].filter((h, k) => !columns[k] && h.trim() !== '' && rows.slice(1).some(cells => (cells[k] || '').trim() !== '')).map(h => brief(h.trim()));
        if (!['name', 'sex', 'colour'].every(c => columns.includes(c))) return { success: false, error: uiText('import_invalid') };
        const loci = GenoData.loci(), skipped = [], notes = [], sameIds = [], touched = [], unread = new Map();
        let count = 0, existing = 0;
        const read = rows.slice(1).map((cells, i) => {
            if (cells.every(c => c.trim() === '')) return null;
            const row = { line: i + 2 };
            // 同じ欄に当たる2つめの列の違う値と、見出しの無い列の値は、使わずに知らせる
            const spare = [];
            cells.forEach((cell, k) => {
                const c = columns[k], value = csvUnguard(writtenText(cell));
                if (c && !row[c]) row[c] = value;
                else if (value && (c ? value !== row[c] : !(rows[0][k] || '').trim())) spare.push(brief(value));
            });
            if (spare.length) unread.set(row, spare);
            row.darknessRead = this._darknessWord(row.darkness || '');
            row.eyeColor = nameKey(row.eyeColor);
            const sex = this._sexWord(row.sex);
            const colour = plainText(row.colour);   // どの羽色かは、サーバーが読む
            return { row, sex, colour, kind: row.name && sex && colour ? JSON.stringify([sex, colour, row.darknessRead, row.eyeColor]) : '' };
        }).filter(Boolean);
        // 記録は性別・羽色・濃さ欄・眼の色だけで決まるので、組ごとに1回だけサーバーに聞く
        const kinds = new Map(read.filter(r => r.kind).map(r => [r.kind, { sex: r.sex, known: {}, unknown: loci, colour: r.colour, darkness: r.row.darknessRead, eyeColor: r.row.eyeColor }])), records = {};
        // 濃さは、記録のダークの遺伝子型（登録の個体は、読んだ答えから引く）
        const darkness = b => GenoData.darknessOf(this.knownView(b)?.recorded) || '', mine = columns.includes('darkness');
        const { failed } = await this._askInMode(async () => {
            (await this.recordsFromForm([...kinds.values()])).forEach((r, i) => { records[[...kinds.keys()][i]] = r; });
            if (mine) await this.views([...this.getAllBirds(), ...read.filter(r => records[r.kind]?.genotype).map(r => ({ sex: r.sex, ...records[r.kind] }))]);
        });
        if (failed) return failed;
        const data = this.withSnapshot(() => {
            const d = this.load() || this._empty();
            this._countNumbers(d, read.map(r => r.row));   // 表に書いてあるコードの番号は、コードの無い行に付けない
            const before = new Set(d.birds.map(b => b.id)), ids = new Set(before);
            const bare = new Map(read.filter(r => !r.row.id && own(records, r.kind)?.genotype).map(({ row, sex, kind }) => [{ ...row, sex, birthDate: this.parseDate(row.birthDate), observed: records[kind].observed, genotype: records[kind].genotype }, row]));
            read.forEach(({ row }) => { if (row.id) row.id = this.idNow(row.id); });   // 書き出したあとで「同じ鳥」とまとめた番号
            const twins = this._twins([...bare.keys()], read.map(r => r.row.id).filter(Boolean), mine ? darkness : () => ''), met = new Set([...twins.keys()].map(b => bare.get(b)));
            read.forEach(({ row, sex, kind }) => {
                if (row.id && ids.has(row.id)) { if (before.has(row.id)) existing++; else sameIds.push(row.line); return; }
                const record = JSON.parse(JSON.stringify(own(records, kind) || { error: true }));
                if (record.error) { skipped.push(row.line); return; }
                if (met.has(row)) { existing++; return; }
                const at = { ...row, id: row.id || this._generateId(), name: `${row.name} #${row.line}`, code: '' };   // 知らせには、行の番号も書く
                notes.push(...this._refusedNotes(at, record.refused));
                if (unread.has(row)) notes.push(this.noteOf(at, 'ignored', unread.get(row)));
                if (row.darknessRead === null) notes.push(this.noteOf(at, 'ignored', [`darkness: ${brief(row.darkness)}`]));
                this._readBirth(at, notes);
                const bird = this._newRecord({ ...Object.fromEntries(this._WORDS.filter(k => k in row).map(k => [k, row[k]])), sex, birthDate: at.birthDate,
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
    _isLater(day) { return !!day && day > localDate(new Date()); },


    /** デモの登録を、最初の状態に戻す。戻せたら true（つながらないときは、いまの登録のまま） */
    async resetDemoData() {
        if (!this.isDemo()) return false;
        let birds;
        try { birds = await whileAsking(this.demoBirds()); } catch (e) { this._emit('notice', askFailure(e), 'error'); return false; }
        if (!this._storeDemo(birds)) return false;
        this._emit('leave'); this._emit('enter');
        return true;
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
 * 鳥の表現型表示名を動的に取得
 * 羽色の記録から、いまの言語の名前を作る
 */
function getPhenotypeDisplay(bird) {
    return BirdDB.phenotypeLabel(bird) || NONE.unknown;
}

/** 祖先の欄（field）の文字に当てはまる個体。番号・「名前 (コード)」・コード・名前の順に見て、当てはまった段の個体を返す。2羽以上なら、欄の性別に合うものを先に取る */
function ancestorMatches(text, field) {
    // 名前だけが同じ、欄と逆の性別の個体は別の鳥。黙って結ぶと、性別が合わないと断られて、祖先の名前を書けない
    const same = name => BirdDB._calls(text, { name }), all = [...BirdDB.getAllBirds(), ...BirdDB.onceBirds()];   // 登録の個体と、消した個体だけを探す（手で書いた祖先は、文字では見分けない: 答えと番号で BirdDB が決める）
    const list = [b => same(b.id), b => same(birdTag(b)), b => same(b.code), b => same(b.name) && !(field && BirdDB.wrongSex(b, field))].map(fits => all.filter(fits)).find(l => l.length) || [];
    const fitting = list.filter(b => GenoData.fitsSide(b, field));
    return list.length > 1 && field && fitting.length ? fitting : list;
}

/** 知らせの種類の重さ（toast の種類）: 引き継いだ・名前が2つある、は説明。ほかは、使わなかったものがある知らせ */
const noteWeight = kind => (['twoNames', 'kept'].includes(kind) ? 'info' : 'error');

/** 外部のファイルの個体の、読めなかったところの知らせ（登録の取り込みと家系図のファイルで同じ文） */
function importNotes(notes) {
    return [...new Set(notes.map(n => n.kind))].map(kind => {
        const items = shortList([...new Set(notes.filter(n => n.kind === kind).map(n => n.text))], undefined, 10);
        return uiText('note_' + kind, { today: localDate(new Date()), birds: items, items });
    });
}

/** 確認の文に出す個体の名前 */
const namesOf = birds => shortList(birds.map(b => birdTag(b)));

/** 親子の食い違い1件（familyConflicts の答え）の、印の付いた文。now: 置いてある個体の、いまの記録（名前・コードは、出すときの値で書く） */
function conflictText({ child, parents, young, loci, excuses }, now = b => b) {
    const names = listed(loci.map(l => locusLabel(l))), pair = paired(parents.map(b => birdTag(now(b))));
    if (child) return labelled(`${MARKS.refused} ${birdTag(now(child))} ← ${pair}`, excuses.length ? withNote(names, eachOf(excuses.map(([l, note]) => `${MARKS.info} ${uiText(note, { locus: locusLabel(l) })}`))) : names);
    return MARKS.refused + ' ' + uiText('brood_conflict', { names: namesOf(young.map(now)), parents: pair, loci: names });
}

/**
 * 親子の組 [子, 父, 母] のうち、遺伝として成り立たないもの。登録も家系図も、ここから genetics.php に聞く（つながらなければ例外）。
 * 個体は mapBird の形で、記録のまま送る（羽色から遺伝子型を補わない: 羽色しか分からない親は、隠れたスプリットを持ちうる）。居ない親は null で、何も分からない個体として聞く。
 * 答えは { child, excuses（どの座位にもありうる説明があるときだけ、[座位, 説明の文の鍵] の一覧）, … }（文は conflictText）。1羽ずつなら成り立つ子たちが、同じ父母からそろっては生まれないときは { child: null, … }。
 * others は、きょうだいとして合わせて見るだけの組（1羽ずつの答えは出さない）
 */
async function familyConflicts(trios, others = []) {
    const size = GenoData.data().maxMapBirds, record = b => { const { sex, ...said } = BirdDB.sent(b); return said; };
    const seen = new Map(), no = b => { const key = b.id || b; if (!seen.has(key)) seen.set(key, seen.size); return seen.get(key); }, litters = new Map(), out = [];
    [...trios, ...others].forEach(([c, s, d]) => {
        if (!s || !d) return;
        const key = `${no(s)} ${no(d)}`, litter = litters.get(key) || { s, d, young: new Map() };
        if (!litter.young.has(no(c))) litter.young.set(no(c), c);
        litters.set(key, litter);
    });
    const broods = [...litters.values()].map(({ s, d, young }) => ({ s, d, young: [...young.values()] })).filter(b => b.young.length > 1);
    const child = c => BirdDB.sent(c);
    for (let i = 0; i < Math.max(trios.length, broods.length); i += size) {
        const some = trios.slice(i, i + size), many = broods.slice(i, i + size);
        const answer = await askServer(JSON.stringify({ action: 'checkConsistency', trios: some.map(([c, s, d]) => ({ sire: record(s), dam: record(d), child: child(c) })),
            broods: many.map(b => ({ sire: record(b.s), dam: record(b.d), children: b.young.map(child) })) }));
        answer.results.forEach((r, j) => {
            if (r.consistent !== false) return;
            const [c, ...parents] = some[j];
            out.push({ child: c, parents: parents.filter(Boolean), loci: r.loci, excuses: Object.entries(r.explained) });
        });
        answer.broods.forEach((loci, j) => {
            if (loci.length) out.push({ child: null, parents: [many[j].s, many[j].d], young: many[j].young, loci, excuses: [] });
        });
    }
    return out;
}

/** 組や計画を出せない理由（BirdDB.lack の形 { error, suggestion }）の箱。登録が足りないなら、登録の画面へ進むボタンも出す */
function lackBox({ error, suggestion }, more = '') {
    const button = BirdDB.lack(BirdDB.getAllBirds()) ? `<p><button type="button" class="btn btn-small btn-outline" data-act="tab" data-id="${TABS.birddb.id}">${tabName(TABS.birddb)}</button></p>` : '';
    return noticeBox('caution', escapeHtml(error), `${suggestion ? `<p>${escapeHtml(suggestion)}</p>` : ''}${more}${button}`);
}
