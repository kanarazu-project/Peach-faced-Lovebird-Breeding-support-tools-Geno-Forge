/**
 * FamilyMap - 一族マップUI
 * UI改善 - コマンド整理、デモ家系図セレクタ、モード制限
 */
'use strict';
/** 家系図のたたんだ欄を描き直すときの、開いているか（いま出ているものと同じ。まだ無ければ first） */
function foldOpen(sel, first) { return (document.querySelector(`details${sel}`)?.open ?? first) ? 'open' : ''; }
const FamilyMap = {
    /** デモの登録を見ているか。正本は BirdDB のモードで、ここには写しを持たない */
    get _demoMode() { return BirdDB.isDemo(); },
    plan: null,   // 見ている繁殖計画 { target: 目標の色, stamp: 立てたときの登録の印 }。自分の家系図を見ていれば null
    get readOnly() { return !!this.plan; },
    _currentDemoFamily: Object.keys(BirdDB.DEMO_FAMILIES)[0],   // いま開いているデモの家系の記号
    /** 家系図のモード: 起きた交配の記録（fact）か、これからの計画（plan）か。今のモードの判定は isFact だけ。ファイル・控えの値を読むのは _readView だけ */
    _FAMILY_MODES: { FACT: 'fact', PLAN: 'plan' },
    familyMode: 'plan',
    get isFact() { return this.familyMode === this._FAMILY_MODES.FACT; },
    data: null,   // いまの家系図（BirdDB.familyOf の形）。このファイルの終わりで、空の家系図を入れる
    targetPosition: null,

    _init() {
        BirdDB.onChange(() => this._recordsChanged());
        // 読みが届いた: 置いてある個体と、その札を描き直す。デモの個体を作り終えたときだけ、何も置いていない家系図にデモの家系を出す（祖先だけ残した作業は替えない）
        BirdDB.on('read', prepared => { if (prepared && this._demoMode && this.isDataEmpty()) this.loadDemoPedigree(); else this.renderUI(); });
        BirdDB.on('leave', () => this._leaveMode());
        BirdDB.on('enter', () => this._enterMode());
        if (!this._restoreWork() && this._demoMode && this.isDataEmpty() && BirdDB.getAllBirds().length) this.loadDemoPedigree();
        this.renderUI();
    },

    /** 作業中の家系図の控え { user: {...}, demo: {...} }。描くたびに残し、再読み込み・計算・言語の切り替え・モードの往復のあとに戻す */
    WORK_KEY: SAVED.WORK,

    /**
     * モードごとの、作業中の家系図の控え方。持ち主は、この窓の保存（sessionStorage。読み込み直しではそこから戻す）
     *   text  この窓の保存に書けなかった作業の全文（書けていれば null）
     *   wrote この窓が最後に読んだ・書いた中身（_state）。変えていなければ書かない（別の窓の作業を、開いただけの家系図で上書きしない）
     *   seen  この窓が最後に読んだ・書いた、このブラウザの控え（文字列）。違っていれば、別の窓が書いた
     *   told  書けなかったことを知らせた（書けるまで、描くたびに同じことを言わない）
     * 次に開く窓のための控えが書けているかは、印を持たず、中身を比べる（_onlyHere）
     */
    _works: {},
    _workOf(mode) { return this._works[mode] ||= { text: null, wrote: undefined, seen: undefined, told: false }; },
    _bare(data) { return JSON.parse(JSON.stringify(data, (k, b) => (b?.dbId ? this._ref({ ...b, dbId: BirdDB.idNow(b.dbId) }) : b))); },   // 登録の個体は、番号と、ここで直した欄だけを比べる（記録の変更は、家系図の変更ではない）
    _state() { return JSON.stringify([this._bare(this.data), this.targetPosition, this.familyMode, this._currentDemoFamily]); },
    _core(data = this.data) {
        const { name, savedAt, ...birds } = this._bare(BirdDB.familyOf(data));
        // 何も書いていない欄は、控えから読んだあとの形（空の欄は無し、書いていない座位は「不明」）にそろえて比べる
        const said = o => Object.fromEntries(Object.entries(o || {}).filter(([, v]) => v !== '' && v !== null)), whole = (g = {}, unknown = GenoData.unknownLoci(g)) => GenoData.sampleGenotype(g, unknown.length ? unknown : undefined);
        const form = b => (!b || b.dbId ? b : { ...b, ...BirdDB.placed({ ...b, observed: said(b.observed), pedigree: said(b.pedigree), genotype: whole(b.genotype) }) });
        return BirdDB.plain(Object.entries(birds).filter(([, b]) => b && (!Array.isArray(b) || b.length)).map(([k, b]) => [k, Array.isArray(b) ? b.map(form) : form(b)]).sort());
    },
    /** 同じ中身の家系図が、いま、保存した一覧にあるか。「保存した」という印は持たない（以前は持っていて、保存した家系図が消される・上書きされると、印だけが残った） */
    _isSaved(core) { return BirdDB.savedFamilyMaps().some(m => !this._whyUnreadable(m) && this._core(m) === core); },
    /** 置き換える前に聞くか */
    _isUnsaved() { const core = this._core(); return !this._demoMode && core !== '[]' && !this._isSaved(core); },
    async _mayReplace() { return !this._isUnsaved() || customConfirm(uiText('replace_map')); },

    /** 同じ名前の家系図に付ける連番か。「家系 (2024)」の年は、名前の一部なので、連番に使わず、連番とも読まない */
    _isCopyNo: n => !/^(?:[01]|[12]\d{3})$/.test(n),
    /** 連番を外した名前（付けるのは _freeName） */
    _plainName(name) { return name.replace(/ \(([1-9]\d*)\)$/, (mark, n) => (this._isCopyNo(n) ? '' : mark)); },
    /** 保存した家系図 maps の名前の集まり（nameKey の形。見た目が同じ名前は、同じ名前と数える） */
    _takenNames: maps => new Set(maps.map(m => nameKey(m?.name))),
    /** 同じ名前があれば、連番を付けた、空いている名前 */
    _freeName(title, taken) { for (let n = 1, name = title; ; name = `${title} (${n})`) { if (!taken.has(nameKey(name))) return name; do n++; while (!this._isCopyNo(n)); } },
    /** 控えの家系図を足す。同じ名前で中身も同じものは足さず、中身が違えば「名前 (2)」として足す。足した数と、読めなかったものを返す。デモでは足さない（自分の家系図に混ざる） */
    async addSaved(maps) {
        if (this._demoMode || !Array.isArray(maps)) return {};
        const plainName = m => this._plainName(String(m.name || '')), key = m => { if (!this._whyUnreadable(m)) return plainName(m) + this._core(this.packed(m)); const { name, savedAt, ...rest } = m; return plainName(m) + JSON.stringify(rest); };
        const nameOf = m => (['string', 'number'].includes(typeof m?.name) ? writtenText(m.name) : ''), why = m => this._whyUnreadable(m) || (nameOf(m) ? '' : uiText('import_invalid'));
        const readable = maps.filter(m => !why(m)), out = { notes: [], mapsUnread: maps.filter(why).map(m => withNote(this._titleOf({ name: nameOf(m) }), why(m))) };
        const has = () => { const seen = new Set(BirdDB.savedFamilyMaps().filter(Boolean).map(key)); return m => seen.has(key(m)); }, wanted = readable.filter((had => m => !had(m))(has()));
        const failed = (n, why) => ({ ...out, mapsFailed: n, mapsReason: why });
        let reads;
        try { reads = await Promise.all(wanted.map(m => this.readMap(m))); } catch (e) { console.warn('[FamilyMap] saved maps not read:', e); return failed(wanted.length, askFailure(e)); }
        if (this._demoMode) return failed(wanted.length, uiText('mode_switched'));   // 待つ間にデモへ替わった
        const had = has(), now = BirdDB.savedFamilyMaps(), names = this._takenNames(now), fresh = reads.filter(r => !had(r.map)).map(({ map, notes }) => {
            const name = names.has(nameKey(map.name)) ? this._freeName(plainName(map), names) : map.name;
            names.add(nameKey(name));
            out.notes.push(...notes.map(n => ({ ...n, text: labelled(name, n.text) })));
            return { ...this.packed(map), name };
        });
        if (!fresh.length) return out;
        const no = BirdDB.storeFamilyMaps([...now, ...fresh]);
        return no ? failed(fresh.length, uiText(no)) : { ...out, maps: fresh.length };
    },

    // ── 保存する家系図の、登録の個体 ── 書くのは番号（dbId）と、家系図の中だけで直した欄（editedHere がその欄の名前）だけ。ほかの中身は、開くたびに登録の記録から引く（写しを書くと、あとで直した記録と食い違う）。
    // 登録から消える・性別が替わるときは、その保存の直前に、最後の中身を家系図へ渡す（_handOver。BirdDB の 'leaving' の知らせで呼ばれる）
    _isRef(b) { return !!b?.dbId && (Object.keys(b).length === 1 || (Array.isArray(b.editedHere) && !b.pedigree)); },
    /** 保存する形の1羽: 番号と、ここで直した欄 */
    _ref(b) { return { dbId: b.dbId, ...(b.editedHere ? { dbUpdated: b.dbUpdated, ...this._mine(b) } : {}) }; },
    /** 家系図の中だけで直した欄と、その名前の一覧 */
    _mine(b) { const mine = this._EDITS.filter(k => b.editedHere?.includes(k)); return mine.length ? { ...Object.fromEntries(mine.map(k => [k, b[k]])), editedHere: mine } : {}; },
    /** 家系図の中だけで直せる欄（置いた形の全部。血縁は、いつも記録から引く） */
    get _EDITS() { return Object.keys(BirdDB.placed({})).filter(k => k !== 'pedigree'); },
    /** b の中身のうち、base（登録の記録）と違う欄。羽色・遺伝子型・性別は互いに合っていなければならないので、どれかが違えば、まとめて */
    _editsOf(b, base, among = this._EDITS) {
        const one = ['sex', 'observed', 'phenotype', 'genotype'], [mine, theirs] = [b, base].map(x => BirdDB.placed(x)), odd = among.filter(k => BirdDB.plain(mine[k]) !== BirdDB.plain(theirs[k]));   // どちらも置いた形で比べる（書いていない欄と空の欄は同じ）
        return this._EDITS.filter(k => odd.includes(k) || (one.includes(k) && odd.some(x => one.includes(x))));
    },
    /** base の中身に、edits の欄だけ b の値を重ねる（edits が空なら、base のまま）。どの版の記録を直したかが書いてなければ、いまの版を直したものとする */
    _over(base, b, edits) { return edits.length ? { ...base, ...this._mine({ ...b, editedHere: edits }), dbUpdated: b.dbUpdated ?? base.dbUpdated } : base; },
    _eachSlot(map, fn) {
        const out = { ...map };
        GenoData.ancestors().filter(p => out[p]).forEach(p => { out[p] = fn(out[p], p); });
        if (Array.isArray(out.offspring)) out.offspring = out.offspring.map(b => (b ? fn(b, 'offspring') : b));
        return out;
    },
    /** 登録の記録に従う個体なら、その記録。記録の性別が位置と合わない個体は null */
    _recordFor(b, p) {
        const record = b?.dbId && BirdDB.recordOf(b.dbId);
        return record && !BirdDB.wrongSex(record, p) ? record : null;
    },
    /** 保存する形 */
    packed(map) { return BirdDB.withSnapshot(() => this._eachSlot(this.opened(map), (b, p) => (b = this._follow(b, p), this._recordFor(b, p) || b.unread ? this._ref(b) : b))); },
    /** 画面で使う形。登録を読めないときなど、引けない番号は、名前の無い個体（unread）として出し、番号は残す */
    opened(map) {
        return this._eachSlot(map, (b, p) => {
            if (!this._isRef(b)) return b;
            const record = BirdDB.recordOf(b.dbId);
            const last = record && !BirdDB.wrongSex(record, p) ? this._fromRecord(record, p) : this._lastSeen(b.dbId, p) || (record && this._fromRecord(record, p));   // 性別が欄と合わない記録は、開いたあとに外して知らせる（_dropWrongSex）
            return this._over(last || { id: b.dbId, dbId: b.dbId, unread: true, dbUpdated: '', ...BirdDB.placed({ sex: GenoData.sexAt(p) }) }, b, b.editedHere || []);
        });
    },
    /** 登録から引けない番号の、最後の中身。消した窓が _handOver で書いた、控えか保存した家系図の中から引く（この窓の作業には番号しか無いので、別の窓が消すと、名前も羽色も失われた） */
    _lastSeen(id, p) {
        const maps = [...Object.values(this._lastWorks()).map(w => w?.data), ...BirdDB.savedFamilyMaps()].filter(m => m && !this._whyUnreadable(m));
        const kept = maps.flatMap(m => this._slotsOf(m)).map(([b]) => b).filter(b => b.dbId === id && !this._isRef(b) && !BirdDB.wrongSex(b, p));
        const found = kept.find(b => !b.editedHere?.length) || kept[0];
        if (!found) return null;
        // その家系図の中だけで直した欄は、登録の最後の中身ではない（ほかの家系図には、分からないままにする）
        const { editedHere = [], ...last } = found, blank = BirdDB.placed({});
        return BirdDB.seated({ ...last, ...Object.fromEntries(editedHere.map(k => [k, blank[k]])) }, p);
    },
    /** 次に開く窓のための控えの家系図を書き替える。読めない・書けなければ、理由を持つ例外 */
    _giveWorks(give) {
        const all = this._lastWorks(), next = Object.fromEntries(Object.entries(all).map(([mode, work]) => [mode, work ? { ...work, data: give(work.data) } : work]));
        this._written(JSON.stringify(next) === JSON.stringify(all) ? BirdDB.lockReason(this.WORK_KEY) : BirdDB.write(this.WORK_KEY, next));
        Object.entries(this._works).forEach(([mode, w]) => { if (w.seen === JSON.stringify(all[mode])) w.seen = JSON.stringify(next[mode]); });
    },
    /** 登録から引けなくなる（性別が替わる）個体の、最後の中身を、番号で置いてある家系図に書く（前に消えて戻った個体の、前の中身も替える）。書けたら ''、書けなければ理由（1つに書けなくても、ほかの置き場所には書く） */
    _handOver(birds) {
        const last = new Map(birds.map(b => [b.dbId, b])), of = b => last.get(b.dbId) || last.get(BirdDB.idNow(b.dbId)), held = (b, p) => (b && !BirdDB.wrongSex(b, p) ? BirdDB.seated(b, p) : null);
        const give = map => (map && typeof map === 'object' ? this._eachSlot(map, (b, p) => { const now = b?.dbId && (held(of(b), p) || (this._isRef(b) && of(b))); return now ? this._over(now, b, b.editedHere || []) : b; }) : map);
        const own = () => {   // この窓の控え（戻すときは、こちらが先）
            const kept = this._ownTexts(), next = Object.fromEntries(Object.entries(kept).map(([mode, text]) => { const work = JSON.parse(text); return [mode, JSON.stringify({ ...work, data: give(work.data) })]; }));
            if (Object.keys(kept).some(mode => kept[mode] !== next[mode])) this._writeOwn(next);
        };
        return [() => this._written(BirdDB.rewriteFamilyMaps(give)), () => this._giveWorks(give), own].map(write => {
            try { write(); return ''; }
            catch (e) { console.warn('[FamilyMap] last records not written:', e.message); return e.reason || 'calc_failed'; }
        }).find(Boolean) || '';
    },

    /**
     * 作業中の家系図の持ち主は、この窓（sessionStorage。写せなければ、このページの変数）。モードの往復・読み込み直し・計算のあとは、ここから戻す。
     * localStorage の控えは、次に開く窓が続きから始めるためのもの（以前はこれが1つだけの置き場所で、モードを往復すると、別の窓の家系図に入れ替わった）
     */
    _keepOwn(mode, work) {
        const text = JSON.stringify(work), kept = this._ownTexts();
        if (kept[mode] !== text || this._workOf(mode).text) this._writeOwn({ ...kept, [mode]: text });
    },
    /** この窓の作業の全文 { モード: 文字列 } を書く。写せなければ、このページの変数に持つ */
    _writeOwn(all) {
        try { Disk.write('session', this.WORK_KEY, JSON.stringify(all)); Object.values(this._works).forEach(w => { w.text = null; }); }
        catch (e) {
            console.warn('[FamilyMap] work not kept in this tab:', e.message);
            Object.entries(all).forEach(([m, t]) => { this._workOf(m).text = t; });
            try { Disk.drop('session', this.WORK_KEY); } catch (e2) { /* 読めもしない: このページの変数だけで持つ */ }   // 前の版の作業を残さない
        }
    },
    /** この窓の作業の全文 { モード: 文字列 } */
    _ownTexts() {
        let kept = {};
        try { kept = JSON.parse(Disk.read('session', this.WORK_KEY) || '{}'); } catch (e) { /* 読めない: このページの変数だけ */ }
        if (!isRecord(kept)) kept = {};
        Object.entries(this._works).forEach(([mode, w]) => { if (w.text) kept[mode] = w.text; });
        return kept;
    },
    _ownWork(mode) { const work = readTable(this._ownTexts()[mode]); return this._isWork(work) && work.data ? work : null; },
    /** 次に開く窓のための控え { モード: 作業 } */
    _lastWorks() { return BirdDB.readSaved(this.WORK_KEY, all => (isRecord(all) ? Object.fromEntries(Object.entries(all).filter(([, w]) => this._isWork(w))) : null), () => ({})); },
    /** 開ける作業か（無いのは可） */
    _isWork(work) { return !work || (isRecord(work) && Array.isArray(work.data?.offspring) && !this._whyUnreadable(work.data) && this._slotsOf(work.data).every(([b]) => this._isRef(b) || isRecord(b.genotype))); },
    /** この窓の作業が、控えにも、保存した一覧にも無いか（この窓を閉じると消える）。デモは作り直せるので、控えに別の窓の作業があれば、それを残す */
    _onlyHere(mode) {
        const own = this._ownWork(mode), core = own ? this._core(own.data) : '[]';
        if (core === '[]') return false;
        const last = this._lastWorks()[mode];
        if (last && (BirdDB.isDemo(mode) || this._core(last.data) === core)) return false;
        return !this._isSaved(core);
    },

    /** BirdDB.write・storeFamilyMaps の答え（書けなかった理由）を受ける。書けていなければ、理由を持つ例外 */
    _written(no) { if (no) throw Object.assign(new Error(no), { reason: no }); },

    _keepWork() {
        if (this.readOnly) return;   // 繁殖計画の表示は、利用者の家系図ではない
        const mode = BirdDB.getMode(), was = this._ownWork(mode), work = { version: BirdDB.DEMO_BUILD, data: this.packed(this.data), targetPosition: this.targetPosition,
            familyMode: this.familyMode, demoFamily: this._currentDemoFamily, window: this._windowMark };
        // kept は、中身が最後に替わった時刻（描いただけでは進めない）
        work.kept = was && JSON.stringify({ ...was, kept: 0 }) === JSON.stringify({ ...work, kept: 0 }) ? was.kept : new Date().toISOString();
        this._keepOwn(mode, work);
        const mine = this._workOf(mode);
        try {
            const now = this._state();
            if ((mine.wrote === now && !this._onlyHere(mode)) || (mine.wrote === undefined && this.isDataEmpty())) { mine.wrote = now; return; }
            const all = this._lastWorks(), other = all[mode];   // 読めなければ、下の BirdDB.write が断る（もう一方のモードの作業を消さない）
            if (!BirdDB.isDemo(mode)) this._keepOther(other);
            // 別の窓の控えと、いま中身が同じ: 同じ家系図を持つ窓の印を残す（残さないと、このあと片方だけが変わったときに、もう片方の作りかけがどこにも残らない）
            if (!BirdDB.isDemo(mode) && other?.data && this._core(other.data) === this._core()) work.twins = this._others(other, JSON.stringify(other) === mine.seen);
            all[mode] = work;
            this._written(BirdDB.write(this.WORK_KEY, all));
            Object.assign(mine, { seen: JSON.stringify(work), wrote: now, told: false });
        } catch (e) {
            console.warn('[FamilyMap] work not kept:', e.message);
            if (!mine.told) showToast(uiText(e.reason || 'calc_failed'), 'error');
            mine.told = true;
        }
    },

    /**
     * この窓の印。開いている間はこの変数が持ち、ページを離れるときに sessionStorage へ渡して、次のページが受け取る（読み込み直し・計算のあとも、同じ窓）。
     * 開いている間は sessionStorage に置かないので、タブを複製すると、複製は新しい印になる
     */
    _windowMark: (() => { try { const mark = Disk.read('session', SAVED.WINDOW); Disk.drop('session', SAVED.WINDOW); return mark; } catch (e) { return null; } })() || `${Date.now()}_${Math.random().toString(36).slice(2, 11)}`,
    leavePage() { try { Disk.write('session', SAVED.WINDOW, this._windowMark); } catch (e) { /* 渡せなければ、次のページは新しい窓として扱われる（作りかけは残る） */ } },
    returnToPage() { try { Disk.drop('session', SAVED.WINDOW); } catch (e) { /* 読めない: 置いていない */ } },
    /** 控えの家系図を持っている、この窓のほかの窓の印。mine はこの窓が書いた・読んだ控え */
    _others(other, mine) { return [mine ? null : other.window, ...(other.twins || [])].filter(w => w && w !== this._windowMark); },
    /**
     * 控えが、この窓の知らないものに替わっている（別の窓で家系図を作っている）: 上書きすると、その作りかけが消える。
     * 名前を付けて保存した家系図に移してから書く（同じ窓の分は、同じ名前に上書きする）
     */
    _keepOther(other) {
        const mine = JSON.stringify(other) === this._workOf(BirdDB.OWN).seen, marks = other?.data ? this._others(other, mine) : [], mark = marks.join();
        if (!marks.length || !Array.isArray(other.data.offspring)) return;
        const core = this._core(other.data);
        if (core === '[]' || core === this._core() || this._isSaved(core)) return;
        const { name, added } = this._saveAside(other, mark);   // 移せなければ上書きしない
        if (added) showToast(uiText('fam_other_kept', { name }), 'info');
    },
    /** 窓 mark の作りかけを、名前を付けて保存した家系図に移す。書けなければ例外。同じ窓の分は、同じ名前に上書きする */
    _saveAside(work, mark) {
        const maps = BirdDB.savedFamilyMaps(), at = maps.findIndex(m => m && mark && m.window === mark), title = uiText('fam_other_window', { time: localTime(new Date(work.kept || Date.now())) });
        const name = at >= 0 ? maps[at].name : this._freeName(title, this._takenNames(maps));
        this._putMap(maps, at, { ...this._savedMap(work, name), window: mark });
        this._written(BirdDB.storeFamilyMaps(maps));
        return { name, added: at < 0 };
    },
    /** 別の窓が控えを書き替えた: この窓の作りかけがどこにも残っていなければ、この窓が残す（この窓を引き継いで開いた窓が直すと、元の窓の分が消えた） */
    storageChanged(key) {
        if (key === null) { this._keepWork(); return; }   // 保存が全部消された: 控えを書き直す
        if (key !== this.WORK_KEY || !this.onlyHere()) return;
        try { this._saveAside(this._ownWork(BirdDB.OWN), this._windowMark); } catch (e) { console.warn('[FamilyMap] work not kept aside:', e.message); }
    },

    /** この窓にしか無い自分の家系図があるか（窓を閉じると消えるので、ページを離れる前に、入口の段が確かめる） */
    onlyHere() { return this._onlyHere(BirdDB.OWN); },

    /** 「戻る」で復元された画面: ほかの画面で進めた作業の控えを読み直す（以前は、古い家系図がそのまま出て、次の操作で新しい控えを上書きした） */
    reread() {
        Object.values(this._works).forEach(w => { w.wrote = undefined; });
        if (!this.readOnly && this._restoreWork()) { this.closeInputModal(); dismissQuestions(); this.renderUI(); }   // 開いている窓と確認は、前の家系図の個体のこと（別の鳥に書き、別の子を外していた）
    },

    _restoreWork() {
        const mode = BirdDB.getMode(), own = this._ownWork(mode);
        const last = this._lastWorks()[mode] || null, work = own && this._isWork(own) ? own : last;
        if (!work) return false;
        if (this._demoMode && work.version !== BirdDB.DEMO_BUILD) return false;   // デモは部品が替わったら作り直す
        if (!BirdDB.isDemo(mode) && last && (work === last || work.window === last.window)) this._workOf(mode).seen = JSON.stringify(last);   // 控えが別の窓のものなら、知らないまま（次に書くときに _keepOther が残す）
        this._open(work.data, work);
        this._currentDemoFamily = work.demoFamily || this._currentDemoFamily;
        if (work === last) { const { twins, ...rest } = work; this._keepOwn(mode, { ...rest, window: this._windowMark }); }   // 引き継いだ作業。最後に替わった時刻も引き継ぐ
        this._workOf(mode).wrote = this._state();   // まだ控えに書けていない作業は、_keepWork が中身を比べて書く
        return true;
    },

    /**
     * データが空かどうかをチェック
     */
    isDataEmpty() {
        return this._core() === '[]';
    },

    /**
     * デモ用プリセット家系図をロード
     * 選んであるデモの家系を出す
     */
    loadDemoPedigree() {
        this.loadDemoFamily(this._currentDemoFamily);
    },

    /**
     * 指定したデモ家系図を読み込む
     * @param {string} familyId - BirdDB.DEMO_FAMILIES の番号
     */
    loadDemoFamily(familyId) {
        const was = this._currentDemoFamily;
        this._currentDemoFamily = familyId;   // 選んだ家系の持ち主。まだ引けなくても、引けたときにこれを出す
        const demoData = BirdDB.demoFamily(familyId);
        if (demoData) {
            this.data = demoData;
            const told = [this._fitChildren(demoData.offspring), ...this._dropMisfits()].filter(Boolean);
            if (told.length) showToast(told.join('\n'), 'info');
            this.targetPosition = null;
            console.log(`[FamilyMap] Demo pedigree loaded (Family ${familyId})`);
            this.renderUI();
        } else {
            if (!BirdDB.needsServer()) { this._currentDemoFamily = was; this.renderUI(); }   // 用意は済んでいて、家系の個体が消してある: 選びを、出ている図に戻す
            showToast(this._noneText(), 'error');
        }
    },

    /** 出せる個体が無いときの文。登録が空なのか、登録はあって当てはまる個体が居ないのか */
    _noneText() { return uiText(BirdDB.getAllBirds().length ? 'no_match' : 'no_birds'); },

    /** 記録から並べた図の、置けない個体（性別が欄と合わない祖先・もう図に居る子）を外し、その知らせの文を返す */
    _dropMisfits() {
        const told = this._dropWrongSex(), drop = (p, text) => { told.push(text); this._put(p, null); };
        this._childPlaces().reverse().forEach(p => { const again = this._birdAt(p) && this._checkCircularReference(p, this._birdAt(p)); if (again) drop(p, labelled(birdTag(this._birdAt(p)), again)); });
        this.data.offspring = this.data.offspring.filter(Boolean);
        return told;
    },
    /** 祖先の位置に、性別の合わない個体が居れば外し、その知らせの文を返す */
    _dropWrongSex() {
        return GenoData.ancestors().map(p => {   // 近い世代から。その上の祖先は、外す個体の父母なので、いっしょに外れる
            if (!this.data[p] || !BirdDB.wrongSex(this.data[p], p)) return '';
            const text = this._wrongSexText(p, this.data[p]), gone = this._leavingWith(p, null), above = Object.keys(gone).map(x => this._getPositionLabelDetailed(x));
            this._takeOff({ ...gone, [p]: null });
            return above.length ? withNote(text, uiText('fam_above_gone', { names: listed(above) })) : text;
        }).filter(Boolean);
    },
    _wrongSexText(p, bird) { return uiText('ancestor_sex', { name: birdTag(bird), role: this._getPositionLabel(p) }); },

    /** 登録から引いた子を置く。上限を超えた分は置かず、その知らせを返す（超えていなければ空）。kept: 前から置いてあった子の数（減らさない） */
    _fitChildren(children, kept = 0) {
        const max = GenoData.data().maxOffspring;
        this.data.offspring = children.slice(0, Math.max(kept, max));
        const n = children.length - this.data.offspring.length;
        return n ? uiText('fmap_children_cut', { n, max }) : '';
    },

    async _mayReplaceAncestors() {
        return !GenoData.ancestors().some(place => this._birdAt(place)) || this._mayReplace();
    },

    /**
     * 自動配置 - 子レイヤーの個体からpedigreeを辿って家系図を自動構築
     * ユーザーモード専用機能
     */
    async autoPopulate() {
        // 子レイヤーに1羽以上セットされているか確認
        const chicks = this.data.offspring.filter(b => b?.dbId), lined = b => Object.values(BirdDB.getBird(b.dbId)?.pedigree || {}).some(Boolean);
        if (!chicks.length) {
            showToast(uiText('auto_populate_no_offspring'), 'error');
            return;
        }
        const birdId = (chicks.find(lined) || chicks[0]).dbId;   // 血統の書いてある、最初の子から（手書きの子が1羽目でも、ほかの子の記録を使う）

        const pedigreeData = BirdDB.autoPopulatePedigree(birdId);
        const { name, savedAt, offspring: found, ...ancestors } = pedigreeData || {};
        if (pedigreeData && Object.values(ancestors).some(Boolean)) {
            if (!await this._mayReplaceAncestors()) return;
            // 現在のoffspringを維持しつつ、pedigreeデータをマージ
            const currentOffspring = this.data.offspring, ownName = this.data.name;
            this.data = pedigreeData;
            if (ownName) this.data.name = ownName;   // 付けてある名前は残す（以前は系統名に替わり、保存すると別の家系図が増えた）
            // 子は現在セットされているものを優先（ユーザーが複数セットしている場合）
            // その後ろに、登録済みの兄弟を足す（以前は探しておいて捨てていた。子は上限まで）
            const placed = new Set(currentOffspring.map(b => b && (b.dbId || b.id)));
            const cut = this._fitChildren([...currentOffspring, ...(found || []).filter(b => !placed.has(b.dbId))], currentOffspring.length);
            const told = [cut, ...this._dropMisfits()].filter(Boolean);
            this.targetPosition = null;
            console.log(`[FamilyMap] Auto-populated pedigree from bird: ${birdId}`);
            this.renderUI();
            showToast([uiText('auto_populate_success'), ...told].join('\n'), told.length ? 'info' : 'success');
        } else {
            showToast(uiText('auto_populate_no_pedigree'), 'error');
        }
    },


    toggleFamilyMode() {
        this.familyMode = this.isFact ? this._FAMILY_MODES.PLAN : this._FAMILY_MODES.FACT;
        this.renderUI();
    },

    /**
     * readOnlyモードを解除して編集モードに戻る
     */
    exitReadOnly() {
        this.clearAllData();
        if (!this._restoreWork() && this._demoMode) this.loadDemoPedigree();
        this.renderUI();
    },

    /** 繁殖計画を見るだけの表示にする。作業中の家系図は控えにあり、exitReadOnly で戻る */
    showPlan({ target, stamp, map }, position = null) {
        if ([target, stamp, map].includes(undefined)) throw new Error('showPlan: missing field');
        this._keepWork();
        this.data = map;
        Object.assign(this, this._readView({ targetPosition: position }, map));   // 計画は、いつも計画モードの図
        this.plan = { target, stamp };
        this.renderUI();
    },

    /** 父と母を組ませてよいか（サーバーの genetics.php が判定する）。つながらない・答えが読めないときは例外 */
    async _validateBreeding(sire, dam, gone = {}) {
        if (!sire || !dam) return { stop: null };
        return (await this.askPair({ ...gone, sire, dam })).validation;
    },

    /** 父と母の組の評価。図に置いた祖先も、血縁に数える */
    askPair(at = {}) {
        const birds = [...this._placedBirds(at, true), ...this._placedYoung(at)], pick = side => birds.find(b => b.place === side);
        return PairJudge.ask(pick('sire'), pick('dam'), !this.isFact, birds);
    },

    /**
     * 図の父母と祖先を、血縁を計算する形で。登録の個体は番号（dbId）、手で入れた個体は、入れたときに決めた番号（id。同じ名前の鳥と同じ鳥かは、入れるときに聞く: _whichHand）、番号が無ければ位置で見分ける（文字から、同じ鳥と決めない）。
     * 血統欄は、図に置いてある祖先と、空いている位置では登録の記録。以前は図の祖先を送らず、同じ祖父母を両側に置いても近交係数が 0% だった。
     * at は、これから置く個体（位置 → 個体。null は、外した図）。between: 図に書いた祖先と子孫の間の空いた欄も、登録に書いてあるその1羽で埋める（埋めないと、登録のその1羽の父母が勝ち、上の欄に書いた祖先が黙って外れた）
     */
    _placedBirds(at = {}, between = false) {
        const map = Object.fromEntries(GenoData.ancestors().map(k => [k, k in at ? at[k] : this.data[k]]).filter(([, b]) => b)), record = k => this._recordOn(map[k], k);
        if (between) GenoData.ancestors().forEach(k => {   // 近い世代から並んでいる
            const [below, side] = GenoData.placeStep(k), up = !map[k] && map[below] && Object.keys(map).some(p => GenoData.isAbove(p, k)) && record(below)?.pedigree[side], known = up && BirdDB.recordOf(up);
            if (known) map[k] = BirdDB.mapBird(known, k);
        });
        const id = k => map[k].dbId || record(k)?.id || map[k].id || BirdDB.PLACE + k;
        // 同じ1羽が2か所に居れば、どちらの欄に書いた父母・遺伝子型・世代数も、その1羽の記録。書いてある値が違えば、図の中で直した欄のほう。それでも決まらなければ、中身の文字の順（どちらの側に書いたかで、答えを変えない。違うことは _doubled が知らせる）
        const numbers = BirdDB.numbering(), number = Object.fromEntries(Object.keys(map).map(k => [k, numbers.record({ id: id(k), sex: GenoData.sexAt(k) }).id]));
        const said = Object.fromEntries(Object.keys(map).map(k => [k, JSON.stringify([BirdDB.sent(map[k]), GenoData.parents().map(side => map[GenoData.upPlace(k, side)]?.name)])]));
        return Object.keys(map).map(k => {
            const places = Object.keys(map).filter(p => number[p] === number[k]).sort((p, q) => !!map[q].editedHere?.length - !!map[p].editedHere?.length || (said[p] < said[q] ? -1 : said[p] > said[q] ? 1 : 0)), sent = places.map(p => BirdDB.sent(map[p]));
            const pedigree = { ...((record(k) || (map[k].dbId && map[k]) || {}).pedigree || {}) };   // 登録にも控えにも無ければ、図に置いたときの写し
            GenoData.ancestors().map(up => [up, places.find(p => map[GenoData.upPlace(p, up)])]).filter(([, p]) => p).sort(([x], [y]) => GenoData.placeDepth(x) - GenoData.placeDepth(y)).forEach(([up, p]) => {
                const now = id(GenoData.upPlace(p, up));
                BirdDB.dropAbove(pedigree, up, pedigree[up], now);
                pedigree[up] = now;
            });
            return { place: k, id: id(k), sex: sent[0].sex, genotype: GenoData.oneBird(sent.map(b => b.genotype)), observed: (sent.find(b => b.observed.baseColor) || sent[0]).observed,
                inbreedingGen: Math.max(...places.map(p => map[p].inbreedingGen || 0)), pedigree };
        });
    },

    /** 家系図の欄 k に置いた個体 b の、登録での記録。手で書いた個体は、その番号（id）の記録で、その欄の性別のものだけ */
    _recordOn(b, k) { return b.dbId ? BirdDB.recordOf(b.dbId) : BirdDB.recordAt(b, k); },
    /**
     * 手で書いた欄 position の個体 bird が、どの鳥か（番号 id）を決める。もうある手で書いた祖先・この図のほかの手で書いた欄（同じ性別）と、名前かコードが同じなら、同じ鳥かを聞く。
     * 同じ鳥と答えたら、その番号。答えなければ、新しい番号（文字から、同じ鳥と決めない）。名前もコードも無い欄は、番号を持たない
     */
    async _whichHand(position, bird) {
        const role = this._getPositionLabel(position), text = birdTag(bird), named = !!BirdDB.handNameOf(bird), hands = named ? BirdDB.handNamesakes(position, bird) : [];
        if (!named) { const { id, ...nameless } = bird; return nameless; }   // 名前もコードも無い欄は、その位置の1羽（番号を持たない）
        const above = id => GenoData.ancestors().some(p => GenoData.lineal(p, position) && !this.data[p]?.dbId && this.data[p]?.id === id);   // その番号の鳥が、この欄の真上・真下に居る: 同じ鳥ではありえないので、聞かない
        for (const kin of hands.filter(k => !above(k.id))) if (await customConfirm(uiText('ancestor_same', { role, text, name: kin.tag, names: namesOf(kin.birds) }))) return { ...bird, id: kin.id };
        const others = new Map();   // この図の、ほかの手で書いた欄: 番号 → 位置の一覧
        GenoData.ancestors().filter(p => p !== position && GenoData.sexAt(p) === GenoData.sexAt(position)).forEach(p => { const b = this.data[p]; if (b && !b.dbId && b.id && !above(b.id) && !hands.some(k => k.id === b.id) && BirdDB.alike(b, bird)) others.set(b.id, [...(others.get(b.id) || []), p]); });
        for (const [id, places] of others) if (await customConfirm(uiText('ancestor_twice', { text, roles: listed([position, ...places].map(p => this._getPositionLabel(p))) }))) return { ...bird, id };
        return { ...bird, id: BirdDB.handId() };
    },

    /** 同じ1羽として数える欄どうしで、書いてある値（羽色・座位・父母）が食い違うもの [[位置, 位置], …]。登録から入れた個体の値は、登録と、図の中で直した欄が決める */
    _doubled() {
        if (this.readOnly) return [];
        // 名前の無い欄（番号が無い）は、位置ごとに別の鳥: 同じ1羽の2か所としては比べない。父母の欄としては「名前の無い鳥」の印で比べる（同じ1羽の片方の親が名前のある鳥で、もう片方が名前の無い鳥なら、食い違い。名前の無い鳥どうしは、比べない）
        const all = this._placedBirds({}, true), nameless = b => String(b.id).startsWith(BirdDB.PLACE), placed = all.filter(b => !nameless(b)), numbers = BirdDB.numbering(), number = Object.fromEntries(all.map(b => [b.place, nameless(b) ? BirdDB.PLACE : numbers.ancestor(b.id, b.place)]));
        // 登録の個体の値は登録が決める。図の中で直した欄だけを比べる。空いた欄を埋めた1羽（_placedBirds の between）は、父母だけを比べる
        const values = p => { const b = this.data[p], sent = b && BirdDB.sent(b), says = field => b && (!b.dbId || b.editedHere?.includes(field)), told = Object.fromEntries(says('genotype') ? BirdDB.knownLoci(sent) : []); return [says('observed') ? sent.observed.baseColor : '', ...GenoData.loci().map(l => told[l]), ...GenoData.parents().map(side => number[GenoData.upPlace(p, side)])]; };
        return placed.flatMap(({ place: p }, i) => placed.slice(i + 1).filter(({ place: q }) => number[p] === number[q] && values(p).some((v, j) => v && values(q)[j] && v !== values(q)[j])).map(({ place: q }) => [p, q]));
    },

    /** 同じ1羽の2か所が食い違うことを言う文。食い違わなければ空 */
    _doubledText() { const twice = this._doubled(); return twice.length ? uiText('fam_twice_differs', { places: eachOf(twice.map(pair => paired(pair.map(p => this._getPositionLabelDetailed(p))))) }) : ''; },
    /** 図の子の記録（父母は図の2羽）。子の記録から決まる親の座位も、組の評価が読む。計画の図の子は、まだ生まれていないので数えない */
    _placedYoung(at = {}) {
        if (this.plan) return [];
        const line = Object.fromEntries(this._placedBirds(at).filter(b => GenoData.parents().includes(b.place)).map(b => [b.place, b.id]));
        return this._childPlaces().map(place => [place, this._birdAt(place)]).filter(([, b]) => b)
            .map(([place, b]) => ({ place, id: b.dbId || BirdDB.PLACE + place, ...BirdDB.sent(b), inbreedingGen: b.inbreedingGen || 0, pedigree: line }));
    },

    /**
     * 全データをクリア（モード切替時に使用）
     */
    clearAllData() {
        this.data = BirdDB.familyOf();
        this.targetPosition = null;
        this.plan = null;
        console.log('[FamilyMap] All data cleared');
    },

    /** モード（デモ・自分の登録）が替わる前に、いまのモードの作業を控える（BirdDB の leave） */
    _leaveMode() { this._keepWork(); },

    /** モードが替わったあとに、そのモードの作業中の家系図を開く */
    _enterMode() {
        this.clearAllData();
        this.familyMode = this._FAMILY_MODES.PLAN;
        if (!this._restoreWork() && this._demoMode && BirdDB.getAllBirds().length) this.loadDemoPedigree();
        this.renderUI();
    },

    renderUI() {
        const container = document.getElementById('familyMapContainer');
        if (!container) return;
        this._followRecords();
        // 入力画面に出す読みを、先にまとめて聞いておく
        this._birds().forEach(b => BirdDB.view(b));
        const isFact = this.isFact;
        const familyModeLabel = isFact ? '📝 ' + uiText('fact_mode') : MARKS.target + ' ' + uiText('plan_mode');
        const familyModeClass = isFact ? 'fact-mode' : 'plan-mode';

        // 現在のマップ名を表示
        const currentMapName = escapeHtml(this._getCurrentMapDisplayName());

        // デモでは、自分の家系図を保存・変更するボタンを止める
        const demoDisabled = this._demoMode;
        const demoDisabledTitle = demoDisabled ? uiText('demo_disabled') : '';

        // デモ家系図セレクタ（デモモード時のみ表示）
        const demoFamilySelector = this._demoMode ? `
            <div class="demo-family-selector">
                <label for="demoFamilySelect">📁 ${uiText('demo_family_select')}</label>
                <select id="demoFamilySelect" onchange="FamilyMap.loadDemoFamily(this.value)">
                    ${Object.entries(BirdDB.DEMO_FAMILIES).map(([mark, f]) => `<option value="${mark}" ${this._currentDemoFamily === mark ? 'selected' : ''}>${labelled(mark, uiText(f.name))}</option>`).join('')}
                </select>
            </div>` : '';

        // readOnlyモード時は編集用UIを非表示
        // Planner出力時はヘッダーバッジと編集モードボタンを非表示
        const readOnlyHeader = this.readOnly ? `
            <div class="family-map-header">
                <div class="current-map-badge">📋 ${uiText('plan_view')}</div>
                <button type="button" class="fmap-btn fmap-btn-main" id="fmapBackToEdit" onclick="FamilyMap.exitReadOnly()">↩ ${uiText('back_to_edit')}</button>
            </div>` : `
            <div class="family-map-header">
                ${demoFamilySelector}
                ${currentMapName && !this._demoMode ? `<div class="current-map-badge">📋 ${currentMapName}</div>` : ''}
                <div class="family-mode-toggle">
                    <button type="button" class="fmap-btn ${familyModeClass}" onclick="FamilyMap.toggleFamilyMode()" title="${uiText('mode_toggle')}">${familyModeLabel}</button>
                    <span class="mode-hint">${uiText(isFact ? 'fact_hint' : 'plan_hint')}</span>
                </div>
            </div>
            <div class="fmap-toolbar">
                <button type="button" class="fmap-btn fmap-btn-main" onclick="FamilyMap.saveSnapshot()" ${demoDisabled ? 'disabled' : ''} title="${demoDisabledTitle}">💾 ${uiText('save')}</button>
                <button type="button" class="fmap-btn" onclick="FamilyMap.showLoadModal()" ${demoDisabled ? 'disabled' : ''} title="${demoDisabledTitle}">📂 ${uiText('load')}</button>
                ${!this._demoMode ? `<button type="button" class="fmap-btn" onclick="FamilyMap.autoPopulate()" title="${uiText('auto_populate_hint')}">🔄 ${uiText('auto_populate')}</button>` : ''}
                <details class="fmap-more" data-esc-closes ${foldOpen('.fmap-more', false)}>
                    <summary class="fmap-btn">⋯ ${uiText('family_more')}</summary>
                    <div class="fmap-more-items">
                        <button type="button" class="fmap-btn" onclick="FamilyMap.exportJSON()">📤 ${uiText('export')}</button>
                        <button type="button" class="fmap-btn" onclick="FamilyMap.showImportModal()" ${demoDisabled ? 'disabled' : ''} title="${demoDisabledTitle}">📥 ${uiText('import')}</button>
                        <button type="button" class="fmap-btn" onclick="FamilyMap.downloadTemplate()">📄 ${uiText('family_sample_dl')}</button>
                        <button type="button" class="fmap-btn" onclick="FamilyMap.clearAll()" ${demoDisabled ? 'disabled' : ''} title="${demoDisabledTitle || uiText('family_clear_hint')}">🗑️ ${uiText('family_clear_section')}</button>
                    </div>
                </details>
            </div>`;

        keepFocus(container, () => { container.innerHTML = `
            ${readOnlyHeader}
            <div id="fmapStale" role="status"></div>
            <div id="fmapConflicts" role="status"></div>
            <div class="fmap-chart">
                <h3 class="fmap-heading">${uiText('parents')}</h3>
                <div class="fmap-pair">
                    ${this._renderCard('sire', uiText('sire'), true)}
                    ${this._renderCard('dam', uiText('dam'), true)}
                </div>
                <div id="inbreedingWarning" class="inbreeding-warning" role="status"></div>
                <h3 class="fmap-heading">🐣 ${uiText('offspring')} (${this.data.offspring.length})</h3>
                <div class="fmap-children" id="offspringGrid">
                    ${this._renderOffspringSlots()}
                    ${this.readOnly ? '' : `<button type="button" class="btn-add-child" onclick="FamilyMap.addOffspring()">＋ ${uiText('family_add_child')}</button>
                    <button type="button" class="btn-add-child" id="addChildFromDb" onclick="FamilyMap.addOffspringFromDB()">${TABS.birddb.icon} ${withNote(uiText('family_add_child'), uiText('from_db'))}</button>`}
                </div>
                <h3 class="fmap-heading">${uiText('family_ancestors')}</h3>
                <div class="fmap-ancestors">
                    ${this._renderAncestors('sire', uiText('paternal_line'))}
                    ${this._renderAncestors('dam', uiText('maternal_line'))}
                </div>
            </div>
            <div class="inference-panel">${this._inferPanel()}</div>
            <div id="inferenceResult" class="inference-result" aria-live="polite">${this._inferenceHtml()}</div>
        `; }, 'addChildFromDb');
        if (!this.readOnly) this._checkParentInbreeding();
        this._keepWork();
        tellHeight(document.querySelector('.inference-panel'), 'panel-height');
        this._showStale();
        this.showConflicts();
    },

    /** 登録から入れたあとに、登録の方が直された個体の位置。家系図で直した値もあるので、黙って替えずに知らせる */
    _staleSlots() {
        if (this.readOnly) return [];
        const slots = this._places().filter(p => this._birdAt(p)?.dbId);
        return slots.filter(p => { const b = this._birdAt(p), now = BirdDB.getBird(b.dbId); return now && b.dbUpdated !== undefined && BirdDB.versionOf(now) !== b.dbUpdated; });
    },
    /** 位置に居る個体の呼び名: 名前（無ければ、位置の名前）とコード */
    _named(p, b = this._birdAt(p)) { return { name: b?.name || this._getPositionLabel(p), code: b?.code }; },
    _callAt(p, b) { return birdTag(this._named(p, b)); },
    /** 登録から入れたあとに、登録から消された個体の名前 */
    _goneNames() {
        return this.readOnly ? [] : this._places().filter(p => { const b = this._birdAt(p); return b?.dbId && !BirdDB.getBird(b.dbId); }).map(p => this._callAt(p));
    },
    _showStale() {
        const el = document.getElementById('fmapStale'), stale = el ? this._staleSlots() : [];
        const moved = el ? this._movedParents() : [], names = listed(moved.map(([p, record]) => this._callAt(p, this._birdAt(p) || record))), twice = el ? this._doubledText() : '';
        const gone = el ? [...new Set(this._goneNames())] : [];
        // 置いたあとに登録の血統が変わって、ありえない並びになった
        const odd = el && !this.readOnly ? BirdDB.withSnapshot(() => this._oddTexts()) : [];
        if (el) el.innerHTML = (this.plan && this.plan.stamp !== BirdDB.stamp() ? noticeBox('caution', escapeHtml(uiText('fam_plan_stale')), '', 'id=\"fmapPlanStale"') : '') + (gone.length ? noticeBox('caution', escapeHtml(uiText('fam_gone', { names: listed(gone) })), '', 'id=\"fmapGone"') : '') + (odd.length ? noticeBox('refused', escapeHtml(odd.join(GenoData.data().joins.any)), '', 'id=\"fmapLoop\"') : '') + (moved.length ? noticeBox('caution', escapeHtml(uiText('fam_parents_moved', { names })), '', 'id=\"fmapMoved"') : '') + (twice ? noticeBox('refused', escapeHtml(twice), '', 'id="fmapTwice"') : '') + (stale.length ? noticeBox('caution', escapeHtml(uiText('fam_stale', { n: stale.length })), `<button type="button" class="btn btn-small btn-outline" id="fmapUpdate" onclick="FamilyMap.updateFromDB()">🔄 ${escapeHtml(uiText('fam_stale_update'))}</button>`, '') : '');
    },
    /** 図の個体（空いた欄の間の個体も）のうち、登録では、いまの父・母の欄とは別の個体が親になっているもの [[位置, 登録の記録], …] */
    _movedParents() {
        if (this._demoMode || this.readOnly) return [];
        const numbers = BirdDB.numbering(), placed = this._placedBirds({}, true), number = Object.fromEntries(placed.map(b => [b.place, numbers.ancestor(b.id, b.place)]));
        const rows = [...placed.map(({ place, id }) => [place, place, this.data[place] ? this._recordOn(this.data[place], place) : BirdDB.recordOf(id)]), ...this._childPlaces().map(p => [p, '', this._birdAt(p)?.dbId && BirdDB.recordOf(this._birdAt(p).dbId)])];
        return rows.filter(([, at, record]) => record && GenoData.parents().some(side => { const own = number[GenoData.upPlace(at, side)], told = record.pedigree?.[side]; return own && told && numbers.ancestor(told, side) !== own; })).map(([p, , record]) => [p, record]);
    },
    async updateFromDB() {
        // 家系図の中だけで直した個体は、直した内容が消えることを先に聞く
        const places = this._staleSlots(), edited = places.filter(p => this._birdAt(p).editedHere).map(p => this._callAt(p));
        if (edited.length && !await customConfirm(uiText('fam_update_edited', { names: listed(edited) }))) return;
        const wrong = [];
        places.forEach(p => {   // 聞いた個体だけ。確認のあいだに登録が変わった個体は、知らせが出たまま残る
            const record = BirdDB.getBird(this._birdAt(p)?.dbId);
            if (record && BirdDB.wrongSex(record, p)) wrong.push(this._wrongSexText(p, record));   // 登録で性別が替わった: この欄には置けない（前の中身のまま、知らせも残る）
            else if (record) this._put(p, this._fromRecord(record, p));
        });
        if (wrong.length) showToast(wrong.join('\n'), 'error');
        this.renderUI();
    },

    /** 父方・母方の、父母より上の祖先（世代ごと）。たたんでも、何羽入っているかを見出しに出す。開閉は、いま出ている欄のまま（初めは、広い画面で開き、狭い画面でたたむ） */
    _renderAncestors(side, title) {
        const places = GenoData.ancestors().filter(k => GenoData.isAbove(k, side)), depth = k => GenoData.placeDepth(k);
        const generations = [...new Set(places.map(depth))].map(n => [n, places.filter(k => depth(k) === n)]);
        const filled = places.filter(k => this.data[k]).length;
        const open = foldOpen(`.fmap-ancestor-side[data-side="${side}"]`, !isNarrow() || GenoData.isAbove(this.targetPosition || '', side));
        return `<details class="fmap-ancestor-side" data-side="${side}" ${open}>
            <summary>${title}<small>${uiText('family_filled')} ${filled} / ${places.length}</small></summary>
            ${generations.map(([n, row]) => `<h4 class="fmap-generation">${uiText(GENERATION_NAMES[n])}</h4>
            <div class="fmap-pair">${row.map(k => this._renderCard(k, ANCESTOR_NAMES[k].short)).join('')}</div>`).join('')}
        </details>`;
    },

    async _checkParentInbreeding() {
        const sire = this.data.sire, dam = this.data.dam;
        const current = newest('pair'), mode = this.familyMode;
        if (!sire || !dam || this._doubled().length) { sayOnce(document.getElementById('inbreedingWarning'), ''); return retryLater('pair'); }   // 同じ1羽の値が食い違う間は、どちらかに決めて「安全」と言わない（_showStale が知らせる）。前に聞いた答えも、やり直しも、もう出さない
        let pair = null, failure = null;
        try { pair = await this.askPair(); } catch (e) { failure = e; }
        // 待つ間に父母かモードが替わったら、前の組の答えは出さない（描き直しのたびに聞き直している）
        if (!current() || this.data.sire !== sire || this.data.dam !== dam || this.familyMode !== mode || this.readOnly) return;
        retryLater('pair', failure, () => this._checkParentInbreeding());
        if (!pair) return sayOnce(document.getElementById('inbreedingWarning'), failureBox(failure));
        const { validation, health: { items } } = pair, brief = PairJudge.brief(pair);
        this._displayBreedingWarning(validation.stop ? validation : items.length ? {} : { warning: validation.warning });
        // 健康評価の画面と同じ判定を、同じ言葉で並べる（近交係数・系統の続けがけ・ダーク2因子など）
        const el = document.getElementById('inbreedingWarning');
        if (!el) return;
        // 近交係数が「血縁の記録が無い」「不明な親は別の個体」と仮定した値なら、健康評価の画面と同じ断りを出す
        const unsure = PairJudge.notes(pair, sire, dam);
        if (unsure.length) {
            el.innerHTML += `<div id="fmapUnsure">${PairJudge.notesHtml(unsure, 'fmap')}</div>`;
        }
        if (brief) el.innerHTML += `<div id="fmapHealth">${brief}</div>`;
    },

    _displayBreedingWarning(validation) {
        const warningEl = document.getElementById('inbreedingWarning');
        if (!warningEl) return;
        const { reason, type, stop, severity, warning } = validation;
        if (reason || warning) {
            warningEl.innerHTML = !reason ? noticeBox('caution', escapeHtml(warning))
                : `<div id="fmapBlock">${HealthGuardian.box(severity, `<p>${escapeHtml(reason)}</p>${stop === 'confirm' ? `<small>${MARKS.info} ${uiText('fact_recordable')}</small>` : ''}`, type === 'absolute' ? undefined : uiText('block_' + type))}</div>`;
        } else {
            warningEl.innerHTML = '';
        }
    },

    /** 画面に出す番号: 登録画面と同じ識別コード（登録から消えていれば、控えに残ったコード） */
    _codeOf: bird => bird.code || NONE.empty,

    /** 札の中身（性別・羽色・名前・コード）と、その読み上げ */
    _face(bird) {
        const colour = getPhenotypeDisplay(bird), code = bird.dbId ? '#' + this._codeOf(bird) : '', sex = GenoData.sexMark(bird.sex) || NONE.unknown;
        return { spoken: [colour, bird.name, code].filter(Boolean).join(' '), html: `<span class="sex-icon">${sex}</span><span class="pheno-color">${escapeHtml(colour)}</span>${bird.name ? `<span class="bird-name">${escapeHtml(bird.name)}</span>` : ''}${code ? `<span class="bird-id">${escapeHtml(code)}</span>` : ''}` };
    },

    /** 推論の帯の中身: 選んである対象と、推論のボタン（押せる条件と、押せない理由）。全体の描画も、対象を選んだときも、これを使う */
    _inferPanel() {
        const target = this.targetPosition, fact = this.isFact;
        const label = target ? escapeHtml(this._getPositionLabelDetailed(target)) : fact ? uiText('not_selected') : uiText('select_target');
        const why = fact ? uiText('fact_no_infer') : target ? '' : uiText('select_target');
        return `<div class="target-info"><span class="target-label">${labelled(uiText('target'))}</span><strong id="targetDisplay" class="target-name">${label}</strong></div>
                <button class="btn btn-primary btn-infer" onclick="FamilyMap.runInference()" id="inferBtn" ${why ? 'disabled' : ''} title="${why}">${TABS.estimator.icon} ${uiText('run_inference')}</button>
                ${fact ? `<div class="infer-mode-notice">${MARKS.info} ${why}</div>` : ''}`;
    },
    /** 推定の対象にするボタン。父母と祖先は印と「対象にする」、子は印だけ */
    _targetButton(position) {
        const active = this.targetPosition === position, can = !this.isFact, child = GenoData.childIndex(position) !== null;
        const text = child ? `${MARKS.target}${active ? uiText('target') : ''}` : `${MARKS.target} ${active ? uiText('target') : uiText('set_as_target')}`;
        return `<button aria-pressed="${active}" aria-label="${escapeHtml(labelled(this._getPositionLabel(position), uiText('set_as_target')))}" class="target-select-btn" onclick="event.stopPropagation(); FamilyMap.setAsTarget('${position}')" ${can ? '' : 'disabled'}>${text}</button>`;
    },

    _renderCard(position, label, isParent = false) {
        const bird = this.data[position];
        const isTarget = this.targetPosition === position;
        const isEmpty = !bird, where = escapeHtml(this._getPositionLabel(position));   // 読み上げでどの欄か分かるように、ボタンの名前に位置を入れる
        const emptyText = this.readOnly ? uiText('unknown') : uiText('click_to_input');   // 見るだけの家系図では、押しても入力できない
        let spoken = emptyText;
        const sexSymbol = GenoData.sexMark(GenoData.sexAt(position));
        let content = '';
        if (isEmpty) {
            content = `<div class="card-empty"><span class="sex-icon">${sexSymbol}</span><span class="empty-text">${emptyText}</span></div>`;
        } else {
            const face = this._face(bird);
            spoken = face.spoken;
            content = `<div class="card-filled">${face.html}</div>`;
        }
        // readOnlyモード時は編集ボタンを非表示
        const actionsHtml = this.readOnly ? '' : `<div class="card-actions"><button class="act-btn" onclick="event.stopPropagation(); FamilyMap.loadFromDB('${position}')" title="${uiText('from_db')}" aria-label="${labelled(where, uiText('from_db'))}">${TABS.birddb.icon}</button>${!isEmpty ? `<button class="act-btn del" onclick="event.stopPropagation(); FamilyMap.clearSlot('${position}')" title="${uiText('clear')}" aria-label="${labelled(where, uiText('clear'))}">${MARKS.remove}</button>` : ''}</div>`;
        // readOnlyモードでも父/母には対象設定ボタンを表示（祖父母には不要）
        const isParentPosition = GenoData.parents().includes(position);
        const showTargetBtn = !this.readOnly || isParentPosition;
        const targetBtnHtml = showTargetBtn ? this._targetButton(position) : '';
        const cardClickHandler = this.readOnly ? '' : `onclick="FamilyMap.openInputModal('${position}')"`;
        return `<div class="bird-card ${isEmpty ? 'empty' : 'filled'} ${isTarget ? 'target' : ''} ${isParent ? 'parent' : ''} ${this.readOnly ? 'readonly' : ''}" data-position="${position}">
            <div class="card-header" ${cardClickHandler}><span class="card-label">${label}${sexSymbol}</span>${actionsHtml}</div>
            <div class="card-body" ${cardClickHandler}${this.readOnly ? '' : ` role="button" tabindex="0" aria-label="${labelled(where, escapeHtml(spoken))}"`}>${content}</div>
            ${targetBtnHtml}
        </div>`;
    },

    _renderOffspringSlots() {
        let html = '';
        const offspring = this.data.offspring;
        offspring.forEach((bird, idx) => {
            const place = GenoData.childPlace(idx), isTarget = this.targetPosition === place;
            const face = this._face(bird), where = escapeHtml(this._getPositionLabel(place));
            // readOnlyモード時は編集ボタンを非表示
            const delBtnHtml = this.readOnly ? '' : `<button class="act-btn del" onclick="event.stopPropagation(); FamilyMap.removeOffspring(${idx})" title="${uiText('clear')}" aria-label="${labelled(where, uiText('clear'))}">${MARKS.remove}</button>`;
            // readOnlyモードでも子には対象設定ボタンを表示
            const targetBtnHtml = this._targetButton(place);
            const clickHandler = this.readOnly ? '' : `onclick="FamilyMap.openInputModal('${place}')"`;
            html += `<div class="child-card ${isTarget ? 'target' : ''} ${this.readOnly ? 'readonly' : ''}" data-position="${place}">
                <div class="child-header" ${clickHandler}><span>${where}</span>${delBtnHtml}</div>
                <div class="child-body" ${clickHandler}${this.readOnly ? '' : ` role="button" tabindex="0" aria-label="${labelled(where, escapeHtml(face.spoken))}"`}>${face.html}</div>
                ${targetBtnHtml}
            </div>`;
        });
        return html;
    },

    setAsTarget(position) {
        if (this.isFact) {
            showToast(uiText('fact_no_infer'), 'error');
            return;
        }

        const previousTarget = this.targetPosition;
        this.targetPosition = position;

        // renderUI() を呼ばず、前の対象と新しい対象のカードだけを直す（スクロールの位置を保つ）
        [previousTarget, position].filter(Boolean).forEach(at => {
            const card = document.querySelector(`[data-position="${at}"]`), button = card?.querySelector('.target-select-btn');
            card?.classList.toggle('target', at === position);
            if (!button) return;
            const focused = button === document.activeElement;
            button.outerHTML = this._targetButton(at);
            if (focused) card.querySelector('.target-select-btn').focus({ preventScroll: true });
        });

        document.querySelector('.inference-panel')?.replaceChildren(document.createRange().createContextualFragment(this._inferPanel()));
        this._drawInference();   // 前の対象の結果を、いまの対象のもののように残さない
        this._keepWork();
    },

    /** 家系図のその位置の個体 */
    _birdAt(position, map = this.data) {
        const i = GenoData.childIndex(position);
        return (i !== null ? map.offspring?.[i] : map[position]) || null;
    },
    /** 家系図のその位置に置く */
    _put(position, bird) {
        const i = GenoData.childIndex(position);
        if (i !== null) this.data.offspring[i] = bird; else this.data[position] = bird;
    },
    /** 子の位置の一覧（置いてある順） */
    _childPlaces() { return this.data.offspring.map((b, i) => GenoData.childPlace(i)); },
    /** 家系図の全部の位置（祖先 → 子） */
    _places() { return [...GenoData.ancestors(), ...this._childPlaces()]; },
    /** 置いてある個体の全部 */
    _birds() { return this._places().map(p => this._birdAt(p)).filter(Boolean); },

    /** 入力欄に出ている値の控え { 欄の名前: 値 }。保存のとき、利用者が変えた欄だけを記録に反映するために使う */
    _formValues(form) {
        return fieldValues([...form.elements].filter(el => el.name).map(el => [el.name, el]));
    },

    /**
     * 開いている入力の窓の1羽の作業。開くたび・閉じるたびに新しく作るので、待つ間に窓が替わったかも、これが同じ物かで分かる。
     *   position 家系図の位置／shown 開いたときに欄に出した値（新しい子なら null。変えた欄だけを記録に反映する）／sex 遺伝子型の欄を作ったときの性別
     *   aside 性別を替えて選べなくなり、よけてある伴性の値／release 確かめる間に止めた欄とボタンを元に戻す（待っていなければ null）
     */
    _newInput: (position = '') => ({ position, shown: null, sex: '', aside: {}, release: null }),

    async openInputModal(position, isNew = false) {
        const opened = Latest.begin('familyInput', this._newInput(position));
        const bird = isNew ? null : this._birdAt(position);
        let view = bird && BirdDB.knownView(bird);
        if (bird && !view) {
            try { [view] = await whileAsking(BirdDB.views([bird])); } catch (e) { Latest.failed('familyInput', opened, e); return; }
            if (!Latest.is('familyInput', opened) || this._birdAt(position) !== bird) return;   // 待つ間に別の個体を開いた・この位置の個体が替わった（隣の子に書き込まない）
        }
        const modal = document.getElementById('birdInputModal');
        const form = modal.querySelector('form');
        const sexSelect = form.elements['bird_sex'];
        const sexDisplay = document.getElementById('sexDisplayOnly');
        const isOffspring = GenoData.childIndex(position) !== null;
        // 子は保存済みの性別を出す（以前は必ずオスに戻していて、メスの子を開いて保存するだけでオスになった）
        const sex = isOffspring && bird ? bird.sex : this.getDefaultSex(position);
        sexSelect.value = GenoData.isSexed(sex) ? sex : GenoData.unsaid();
        sexSelect.hidden = !isOffspring; sexDisplay.hidden = isOffspring;
        if (!isOffspring) sexDisplay.textContent = `${GenoData.sexMark(sex)} ${withNote(uiText(sex), uiText('fixed'))}`;
        this.updateModalGenotypeOptions();
        const colour = bird?.observed?.baseColor || '';   // 新しい個体は「不明」から始める（書いていない羽色を、グリーンと言わない）
        form.elements['bird_name'].value = (bird && bird.name) || '';
        form.elements['bird_' + INPUT_LOOK.colour].value = colour;
        showEyes();
        GenoData.loci().forEach(locus => setGenotype(form.elements['geno_' + locus], locus, (view && view.recorded[locus]) || ''));
        opened.shown = this._formValues(form);
        trackInput(modal);
        openModal(modal);
    },

    getDefaultSex(position) {
        return GenoData.sexAt(position) || GenoData.sexAt('sire');   // 子の位置は決まらない: 欄の初めの値
    },

    updateModalGenotypeOptions() {
        const modal = document.getElementById('birdInputModal');
        if (!modal) return;
        const container = modal.querySelector('#familyGenotypeFields');
        if (!container) return;
        const input = Latest.now('familyInput'), fields = () => [...container.querySelectorAll('select')].map(el => [el.name.replace('geno_', ''), el]);
        const { bird_sex: sex } = this._formValues(modal.querySelector('form')), before = fieldValues(fields());   // 欄を作り直しても、入れた値は残す（登録画面と同じ carryBySex）
        genotypeFields(container, sex, locus => ({ name: `geno_${locus}` }));
        const lost = input.sex ? carryBySex(input.aside, input.sex, sex, before, fields()) : '';   // 開いたばかりの欄に、前の個体の値を引き継がない
        input.sex = sex;
        if (lost) showToast(uiText('sex_loci_cleared', { loci: lost }));
        linkLabels(modal);
    },

    /** × ・キャンセル・Esc: 入力の途中なら、破棄してよいか聞いてから閉じる */
    async requestCloseInput() { if (await confirmDiscard(document.getElementById('birdInputModal'))) this.closeInputModal(); },

    closeInputModal() { Latest.now('familyInput')?.release?.(); Latest.end('familyInput'); closeModal(document.getElementById('birdInputModal')); },

    /**
     * 入力欄から個体の記録を作る。元の記録（prev）があれば、開いたときの値から変わった欄だけを反映し、ほかは元のまま残す
     * （ID・羽色の出どころ・ハプロタイプ・「不明」の一覧など、画面に欄の無い記録を消さない）。
     * 遺伝子型は、直した座位だけを genetics.php の BirdRecord が記録に反映する。つながらないときは例外
     */
    async _birdFromForm(form, prev, sex) {
        const { shown } = Latest.now('familyInput'), now = this._formValues(form), changed = name => now[name] !== shown[name];
        const bird = { ...(prev || BirdDB.placed({})) };
        if (!prev || changed('bird_sex') || GenoData.isSexed(sex)) bird.sex = sex;   // 性別不明の記録を無変更で保存したら、元の値のまま
        if (changed('bird_name')) { bird.name = writtenText(now['bird_name']); if (!bird.dbId && !(prev && BirdDB.sameName(prev, bird))) delete bird.id; }   // 手で書いた欄の名前を、別の名前に替えた: 前の番号（別の名前の鳥）は、もう指さない。大文字小文字・全角半角・前後の空白だけの違いは、同じ名前（番号はそのまま。_saveInput も、同じ sameName で、聞き直さない）
        const loci = GenoData.loci(), touched = loci.filter(l => changed('geno_' + l)), recoloured = changed('bird_' + INPUT_LOOK.colour);
        if (!touched.length && !recoloured && (!prev || bird.sex === prev.sex)) return bird;
        const answer = await answered(askServer(JSON.stringify({ action: 'genotype', bird: BirdDB.sent({ ...bird, sex: (prev || bird).sex }),
            values: Object.fromEntries(loci.map(l => [l, now['geno_' + l]])), changed: touched, sex: bird.sex, ...(recoloured ? { colour: now['bird_' + INPUT_LOOK.colour] } : {}) })));
        if (answer.error) return { refused: recordRefusal(answer), field: 'bird_' + INPUT_LOOK.colour };
        const { phenotype, ...rest } = bird;   // 前の羽色に付いていた独自の名前は残さない（登録の updateBird と同じ）
        return { ...rest, phenotype: '', genotype: answer.genotype, observed: answer.observed };
    },

    async saveBirdInput(event) {
        event.preventDefault();
        const button = event.target.querySelector('[type="submit"]'), input = Latest.now('familyInput');
        if (input.release) return;
        const field = await holdForm(input, event.target, button, () => this._saveInput(event));
        if (field) { field.scrollIntoView({ block: 'center' }); field.focus({ preventScroll: true }); }   // 断った欄へ動かす（確かめる間は欄を止めているので、解いてから）
    },

    async _saveInput(event) {
        // 確かめる間に窓を閉じた（または別の個体を開いた）ら、保存しない。以前は、閉じて捨てたはずの子が、あとから家系図に加わった
        const opened = Latest.now('familyInput'), closed = () => !Latest.is('familyInput', opened) || this.readOnly;   // 繁殖計画の表示に替わっていても、計画の図へは書かない
        const { position } = opened;
        const form = event.target;
        const child = GenoData.childIndex(position) !== null, sex = child ? this._formValues(form).bird_sex : GenoData.sexAt(position);
        // 入力欄から個体を作る（from: 元にする記録）。作れなければ、理由を知らせて null。直す欄は refused に入る
        let refused = null, mine = [];   // mine: この窓で変えた欄
        const read = async from => {
            let made;
            try { made = await this._birdFromForm(form, from, sex); } catch (e) { if (!closed()) showToast(askFailure(e), 'error'); return null; }
            if (closed()) return null;
            if (made.refused) { showToast(made.refused, 'error'); refused = form.elements[made.field]; return null; }
            mine = from ? this._editsOf(made, from) : [];
            return made;
        };
        const prev = this._birdAt(position);
        let bird = await read(prev), gone = {};   // gone: 別の鳥に替わるので、いっしょに外す祖先
        if (!bird) return refused;
        // 手で書いた名前が登録の個体と同じ: 同じ鳥なら、その個体の血縁を数える（以前は黙って別の鳥として扱い、近い血縁の組を「安全」と出した）
        if (!child && !bird.dbId && bird.name && !BirdDB.isUnknownName(bird.name) && nameKey(this._birdAt(position)?.name) !== nameKey(bird.name)) {
            const same = ancestorMatches(bird.name, position);
            if (same.length === 1) {
                if (await customConfirm(uiText('fam_same_bird', { text: bird.name, name: birdTag(same[0]) }))) {
                    // 登録の記録に、いま変えた欄だけを重ねる（名前だけを書いたのなら、登録の記録のまま置く）。この欄に手で書いてあって使わないものは、言う
                    const kept = this._fromRecord(same[0], position);
                    gone = this._leavingWith(position, kept);
                    const loop = this._checkCircularReference(position, kept, gone);
                    if (loop) { showToast(loop, 'error'); return; }
                    if (!await this._mayDropAbove(position, gone)) return;
                    if (!(bird = await read(kept))) return refused;
                    bird.name = kept.name; mine = mine.filter(k => k !== 'name');
                    const unused = BirdDB.unlike(prev, kept); if (unused.length) BirdDB.tellKept([], unused);
                }
            } else if (same.length && !await customConfirm(uiText('ancestor_many', { role: this._getPositionLabel(position), text: bird.name, names: namesOf(same), form: BirdDB.refForm() }))) return;
            if (closed()) return;
        }
        // 手で書いた欄: どの鳥かは、番号。新しく書いた・名前かコードを書き替えたら、同じ名前の鳥と同じ鳥かを聞いて決める（書き替えていなければ、前のまま。輪になるかは、どの鳥かが決まってから見る）
        if (!child && !bird.dbId && !(prev && !prev.dbId && BirdDB.sameName(prev, bird))) { bird = await this._whichHand(position, bird); if (closed()) return; }
        const loop = this._checkCircularReference(position, bird, gone);
        if (loop) { showToast(loop, 'error'); return form.elements['bird_name']; }
        if (!await this._mayPlace(position, bird, closed, answered, gone)) return;
        // 登録から入れた個体を家系図で直した: 登録は変わらないことを伝える
        const before = this._birdAt(position);
        const { editedHere: was = [], ...plain } = bird, record = this._recordFor(plain, position), here = !bird.dbId ? [] : this._EDITS.filter(k => was.includes(k) || mine.includes(k)), edits = record ? this._editsOf(plain, this._fromRecord(record, position), here) : here;   // 登録とただ比べない: 確かめる間に別の窓が直した欄まで、ここで直したことになる
        if (edits.length && before && this._content(before) !== this._content(plain)) showToast(uiText('fam_edited_here'), 'info');
        this._takeOff(gone);
        this._put(position, edits.length ? { ...plain, editedHere: edits } : plain);
        this.closeInputModal();
        clearErrors();
        this.renderUI();
    },

    /**
     * その位置へ入れてよいか。欄に書いた個体も、登録から選んだ個体も、ここを通る（以前は、登録から選ぶと素通りした）。
     * 親子の遺伝の食い違い → 父母の組の判定、の順に確かめ、断る・聞くはこの中で済ませる。closed: 待つ間に、入れる相手が閉じたか。wait: 答えを待つ間の止め方（入力の窓は、欄だけを止めていて「破棄しますか」と聞けるので、その答えも待つ）。gone: いっしょに外す祖先
     * 登録の記録（消した個体の控えも）をそのまま置くとき（どの道からでも）は、直すのは記録のほうなので、親子の食い違いは断らず、図の上に出す（showConflicts）
     */
    async _mayPlace(position, bird, closed, wait = answered, gone = {}) {
        const record = BirdDB.recordOf(bird.dbId), recorded = !!record && this._content(bird) === this._content(this._fromRecord(record, position));
        // 羽色・遺伝子型・性別に触っていなければ（名前だけ直した）、前からある食い違いでは断らない（図の上に出してある）
        const old = this._birdAt(position), traits = b => JSON.stringify([b.sex, b.genotype || {}, b.observed?.baseColor]);
        const asked = recorded || old && traits(old) === traits(bird) ? null : await wait(this.checkGeneticConsistency(position, bird, gone)), skipped = asked?.skipped, found = skipped ? null : asked;
        if (closed()) return false;
        // 照合を聞けなくても記録はできる。ただし、入れると決まったら、確かめていないことと、その理由を伝える
        const place = () => { if (skipped) showToast(uiText('fam_check_skipped', { reason: askFailure(skipped) }), 'info'); return true; };
        // 不完全浸透で説明のつく食い違いは、実際の記録としてはありうる: 確かめてから入れる
        if (found && !(found.possible && this.isFact)) { showToast(found.text, 'error'); return false; }
        if (found && (!await customConfirm(`${found.text}\n\n${uiText('fact_continue')}`) || closed())) return false;
        const pair = { sire: this.data.sire, dam: this.data.dam, [position]: bird };
        // 同じ鳥のまま（無変更・名前の書き方や羽色だけを直した）なら、父母の組は前と同じ: もう図にある組を、もう1度断らない・聞かない
        const kept = !!old && (old.dbId || null) === (bird.dbId || null) && (old.id || null) === (bird.id || null);
        if (!GenoData.parents().includes(position) || !pair.sire || !pair.dam || kept) return place();
        let validation;
        // つながらなければ、確かめられないので入れない
        try { validation = await wait(this._validateBreeding(pair.sire, pair.dam, gone)); } catch (e) { if (!closed()) showToast(askFailure(e), 'error'); return false; }
        if (closed()) return false;
        if (validation.stop === 'refuse') { showToast(validation.reason, 'error'); return false; }
        return (!validation.stop || (await customConfirm(`${validation.reason}\n\n${uiText('fact_recordable')}\n${uiText('fact_continue')}`) && !closed())) && place();
    },

    /** 子をもう1羽足せるか */
    _canAddOffspring() {
        const no = this._tooMany(this.data.offspring.length + 1);
        if (no) showToast(no, 'error');
        return !no;
    },

    addOffspring() {
        if (!this._canAddOffspring()) return;
        // 子は保存したときに加える（以前は先に空の子を足していて、キャンセルすると羽色不明のオスが残り、推定にも送られた）
        this.openInputModal(GenoData.childPlace(this.data.offspring.length), true);
    },

    /** 登録済みの個体を子として足す（「自動配置」は、この子の血統から家系図を作る） */
    addOffspringFromDB() {
        if (this._canAddOffspring()) return this.loadFromDB(GenoData.childPlace(this.data.offspring.length));
    },

    async removeOffspring(idx) {
        if (await customConfirm(this._removeMessage(GenoData.childPlace(idx)))) {
            this.data.offspring.splice(idx, 1);
            // 後ろの子は番号が1つ詰まるので、推定対象の番号も詰める（以前は、対象が次の個体に替わっていた）
            const t = GenoData.childIndex(this.targetPosition);
            if (t !== null && t >= idx) this.targetPosition = t === idx ? null : GenoData.childPlace(t - 1);
            this.renderUI();
        }
    },

    _removeMessage(position, more = []) {
        return uiText('delete_one', { name: listed([position, ...more].map(p => this._getPositionLabelDetailed(p))) });
    },

    /** 位置 position の個体が別の鳥 next に替わる・外れる（null）とき、いっしょに外す祖先 { 位置: null }。上の欄は、前の個体の父母だから（規則は BirdDB.dropAbove）。空いていた欄に入れるとき・同じ鳥のときは、外さない */
    _leavingWith(position, next) {
        const now = this._birdAt(position), map = { ...this.data }, number = b => b && (this._recordOn(b, position)?.id || b.dbId || b.id || BirdDB.PLACE);
        if (now && GenoData.childIndex(position) === null) BirdDB.dropAbove(map, position, number(now), number(next));
        return Object.fromEntries(GenoData.ancestors().filter(p => this.data[p] && !map[p]).map(p => [p, null]));
    },
    /** 別の鳥に替えると、その上の祖先 gone も外れる: 外れるものがあれば、聞く */
    async _mayDropAbove(position, gone) {
        const above = Object.keys(gone);
        return !above.length || customConfirm(uiText('fam_replace_above', { name: this._callAt(position), names: listed(above.map(p => this._getPositionLabelDetailed(p))) }));
    },
    /** 位置の個体を外す */
    _takeOff(gone) { Object.keys(gone).forEach(p => { this._put(p, null); if (this.targetPosition === p) this.targetPosition = null; }); },

    async clearSlot(position) {
        const child = GenoData.childIndex(position);
        if (child !== null) return this.removeOffspring(child);
        const gone = this._leavingWith(position, null);
        if (!await customConfirm(this._removeMessage(position, Object.keys(gone)))) return;
        this._takeOff({ ...gone, [position]: null });
        this.renderUI();
        document.querySelector(`[data-position="${position}"] .card-body`)?.focus({ preventScroll: true });   // 外した欄に留まる
    },

    /** 登録済みの個体から選んで入れる。自分の祖先や子孫の位置にすでに入っている個体は入れない */
    async loadFromDB(position) {
        const expectedSex = GenoData.sexAt(position), birds = BirdDB.getAllBirds(), filtered = birds.filter(b => !BirdDB.wrongSex(b, position));
        if (!filtered.length) { showToast(this._noneText(), 'error'); return; }
        const sexMark = expectedSex ? ' ' + GenoData.sexMark(expectedSex) : '';
        const idx = await customSelect(labelled(this._getPositionLabel(position), uiText('pick_bird') + sexMark),
            filtered.map(b => ({ label: birdLine(b) })));
        if (idx === null) return;
        const selected = filtered[idx], gone = this._leavingWith(position, this._fromRecord(selected, position)), conflict = this._checkCircularReference(position, this._fromRecord(selected, position), gone);
        if (conflict) { showToast(conflict, 'error'); return; }
        const now = this._birdAt(position);
        if (!await this._mayDropAbove(position, gone)) return;
        if (now?.editedHere && !await customConfirm(uiText('fam_update_edited', { names: this._callAt(position) }))) return;
        const birdData = this._fromRecord(selected, position), map = this.data;
        const current = newest('submit');   // 待つ間は画面を止める（待つ間に書いた・外した欄を、あとから届いた答えで上書きした）。「戻る」で画面を移ったら入れない
        if (!await this._mayPlace(position, birdData, () => this.readOnly || this.data !== map || !current(), whileAsking, gone)) return;
        this._takeOff(gone);
        this._put(position, birdData);
        this.renderUI();
    },

    /** 置いた個体の中身（登録の記録と比べる形）。比べる欄は書き並べない: 置いた形（placed。書いていない欄は空）の全部。版と、記録から引く血縁だけを除く */
    _content(b) {
        const { dbUpdated, pedigree, unread, editedHere, ...x } = { ...b, ...BirdDB.placed(b) };
        return BirdDB.plain(x);
    },
    /** 登録の記録から、家系図に置く個体を作る */
    _fromRecord(record, p) { return BirdDB.mapBird(record, p); },

    /**
     * 家系図に置いた登録済みの個体は、登録の記録が正本。いまの記録の中身にそろえる。
     * 家系図の中だけで直した欄（editedHere）は利用者がここで書いた値なので替えず、登録が変わったら知らせる（_showStale）。ほかの欄は記録に従う。
     * 登録から消えた個体は、最後の中身のまま残る
     */
    _follow(b, p) {
        const id = b?.dbId && BirdDB.idNow(b.dbId);
        if (id && id !== b.dbId) b = { ...b, id, dbId: id };   // 同じ鳥だと分かって、まとめた先の番号になった
        else if (b && !b.dbId && GenoData.ancestors().includes(p)) b = this._asRecorded(b, BirdDB.recordAt(b, p));
        const record = this._recordFor(b, p);
        if (!record) return b;
        const now = this._fromRecord(record, p);
        if (!b.editedHere && GenoData.isSexed(b.sex) !== GenoData.isSexed(now.sex)) b = { ...b, sex: now.sex };   // 記録に性別が無ければ、ほかの子の親の欄から読む。読めるように・読めなくなっただけで、ここで直したことにしない
        // 印が無く、記録が変わっていないのに中身が違う: 手で直したファイルでの、家系図の中だけの変更
        const own = b.editedHere || (!b.unread && now.dbUpdated && (b.dbUpdated === undefined || b.dbUpdated === now.dbUpdated) ? this._EDITS : []);
        const next = this._over(now, b, this._editsOf(b, now, own));
        if (this._content(next) !== this._content(b) || b.unread) return next;
        const { editedHere, ...rest } = next; delete b.editedHere;
        return Object.assign(b, { dbUpdated: rest.dbUpdated, pedigree: rest.pedigree }, editedHere && { editedHere });
    },
    /** 手で置いた祖先 b の、登録での記録 to が、もう手で書いた文字でなければ、その個体にする（登録して「同じ鳥」と答えた）。文字だけが直っていれば、その文字にする。羽色・遺伝子型を手で書いてあって記録と違えば、この図の中だけの値として残す */
    _asRecorded(b, to) {
        if (!to || (to.written && BirdDB.sameName(to, b))) return b;
        if (to.written) return { ...b, name: to.name, code: to.code };
        return { ...b, id: to.id, dbId: to.id, dbUpdated: '', name: to.name, code: to.code, editedHere: BirdDB.unlike(b, to).length ? ['observed', 'phenotype', 'genotype'] : [] };
    },
    /** 置いてある全部の個体を、いまの記録にそろえる。登録の変更で中身が替わったら true */
    _followRecords() {
        if (this.readOnly) return false;   // 繁殖計画の表示は、立てたときの個体を出す
        let moved = false;
        BirdDB.withSnapshot(() => { Object.assign(this.data, this._eachSlot(this.data, (b, p) => { const now = this._follow(b, p); moved = moved || now !== b; return now; })); });
        return moved;
    },

    /** 登録が変わった（BirdDB.onChange）: 置いてある個体が変わったときだけ描き直す（推論の結果は前の記録のものなので消える） */
    _recordsChanged() { if (this._followRecords()) this.renderUI(); else { this._showStale(); this._drawInference(); if (!this.readOnly) this._checkParentInbreeding(); } },   // 血縁は、置いていない個体の記録でも変わるので、登録が変わるたびに聞き直す

    async clearAll() {
        const count = this._birds().length;
        if (await customConfirm(uiText('confirm_clear', { n: count }) + (this._isUnsaved() ? '\n' + uiText('clear_unsaved') : ''))) {
            this.data = BirdDB.familyOf();
            this.targetPosition = null;
            this.renderUI();
        }
    },

    _getPositionLabel(position) {
        const child = GenoData.childIndex(position);
        if (child !== null) return `${uiText('child')}${child + 1}`;
        return BirdDB.positionName(position);
    },

    _getPositionLabelDetailed(position) {
        const bird = this._birdAt(position), label = this._getPositionLabel(position);
        return bird?.name || bird?.code || bird?.dbId ? labelled(label, birdTag(bird)) : label;
    },

    async runInference(scroll = true) {
        if (this.isFact) { showToast(uiText('fact_no_infer'), 'error'); return; }
        if (!this.targetPosition) { showToast(uiText('select_target'), 'error'); return; }
        const odd = BirdDB.withSnapshot(() => this._oddTexts()[0] || this._doubledText());   // 読み込んだファイルの、自分の祖先に居る個体・同じ1羽の、食い違う2か所（どちらかに決めて答えない）
        if (odd) { showToast(odd, 'error'); return; }
        const mine = Latest.begin('inference', { asked: this._question(), result: null, failure: null });
        this._drawInference();
        try {
            mine.result = await askServer(mine.asked);
        } catch (e) { mine.failure = e; console.error('Inference failed:', e); }
        if (!Latest.is('inference', mine)) return;   // もう一度押された: あとの問い合わせの答えを出す
        this._drawInference();
        // 「推論実行」は画面の下にいつも出ているので、押した場所から結果まで動かす
        if (scroll && this._inferenceHtml()) document.getElementById('inferenceResult').scrollIntoView({ block: 'start' });
    },

    // 最後に聞いた推論は Latest の 'inference': { asked: 聞いた問い, result: 答え, failure: 聞けなかった理由 }。どちらも null なら、答えを待っている
    /** いまの家系図と対象での、推論の問い */
    _question() { return JSON.stringify({ action: 'infer', target: this.targetPosition, birds: this.collectBirdsForInference() }); },
    /** いまの問いを聞いてあるか（答えを待つ間も・つながらなかったときも。替えた言語のページで、聞き直す） */
    askedInference() { return !!this._inferenceHtml(); },
    _drawInference() { const el = document.getElementById('inferenceResult'); keepFocus(el, () => { el.innerHTML = this._inferenceHtml(); }); },
    /** 推論の枠の中身。聞いた問いが、いまの家系図と対象の問いと同じ間だけ出す（以前は、メスの対象にオスの結果が出た） */
    _inferenceHtml() {
        const { asked, result, failure } = Latest.now('inference') || {};
        if (!asked || this.isFact || !this.targetPosition || asked !== this._question()) return '';
        if (!result && !failure) return waitingBox(uiText('inferring'));
        return result ? this._resultHtml(result) : failureBox(failure);
    },

    /** 推論に送る記録。計算に使うものだけにする（名前・コードはサーバーに送らない） */
    collectBirdsForInference() {
        const birds = [], numbers = BirdDB.numbering();
        // 手で入れた祖先は、血縁の計算（_placedBirds）と同じく、番号（id）が同じなら同じ1羽（同じ名前でも、番号が違えば別の鳥）
        const placed = [...this._placedBirds().filter(b => !String(b.id).startsWith(BirdDB.PLACE)), ...this._childPlaces().map(place => ({ place, id: this._birdAt(place)?.dbId })).filter(b => b.id)];
        const same = new Map(placed.map(b => [b.place, numbers.ancestor(b.id, b.place)]));
        // 同じ登録の個体が2か所に居れば、同じ番号（その場かぎりの通し番号）を付ける。サーバーは、同じ1羽として数える
        const asInput = (bird, position) => ({ ...BirdDB.sent(bird), position, ...(same.has(position) ? { individual: same.get(position) } : {}) });
        this._places().forEach(pos => { const bird = this._birdAt(pos); if (bird) birds.push(asInput(bird, pos)); });
        // 空欄の祖先を推定する: 性別だけが分かる個体として送る
        const blank = this.targetPosition;
        if (blank && !this._birdAt(blank)) birds.push(asInput({ sex: GenoData.sexAt(blank) }, blank));
        return birds;
    },

    /** 推論結果の表示。確率・確信度は genetics.php（FamilyEstimatorV3）の計算結果をそのまま出す */
    _resultHtml(result) {
        const conf = result.confidence;
        let html = `<div class="inference-success">${resultHead(TABS.family, uiText('inference_result'))}<p class="result-parents">${escapeHtml(labelled(uiText('target')))} ${escapeHtml(this._getPositionLabelDetailed(this.targetPosition))}</p>`;
        if (!this._birdAt(this.targetPosition)) html += `<p id="famBlankTarget"><small>${MARKS.info} ${escapeHtml(uiText('fam_blank_target'))}</small></p>`;
        if (conf.inconsistentLoci.length) {
            html += noticeBox('refused', escapeHtml(labelled(uiText('fam_inconsistent'), listed(conf.inconsistentLoci.map(l => locusLabel(l))))));
        } else {
            html += `<div class="confidence-summary"><div>${escapeHtml(labelled(uiText('fam_mean_locus_conf')))} <strong>${escapeHtml(withSign(conf.meanLocusText))}</strong></div>`
                + `<div>${escapeHtml(labelled(uiText('fam_all_loci_conf')))} ${noted(`<strong>${conf.allLociAbout ? '≈ ' : ''}${escapeHtml(withSign(conf.allLociText))}</strong>`, conf.allLociExact ? '' : `<small>${escapeHtml(uiText('fam_all_loci_approx'))}</small>`)}</div>`
                + `<small>${escapeHtml(uiText('fam_conf_note'))} ${escapeHtml(uiText('fam_assumptions'))}</small></div>`;
        }
        // 組で推定した座位（ダークとバイオレット、性別が不明の個体の性別と伴性の座位）: 座位ごとの一番を並べただけでは、組の確率が分からない
        [conf.jointTop, conf.sexTop].filter(Boolean).forEach(top => {
            const loci = [...(top.sex ? [uiText('sex')] : []), ...top.loci.map(l => locusLabel(l))].join(GenoData.data().joins.mixed), genotypes = [...(top.sex ? [GenoData.sexMark(top.sex)] : []), ...top.genotypes].join(' ');
            html += `<div class="fam-joint-top"><small>${MARKS.info} ${escapeHtml(uiText('fam_joint_top', { loci, genotypes, p: top.percent }))}</small></div>`;
        });
        result.inputIssues.forEach(({ position, locus, value }) => { html += noticeBox('caution', escapeHtml(uiText('fam_input_issue', { value: eachOf([this._getPositionLabel(position), `${locusLabel(locus)} = ${value}`]) }))); });
        if (result.clashing.length) html += noticeBox('caution', escapeHtml(uiText('note_clashing', { birds: listed(result.clashing.map(p => this._callAt(p))) })), '', 'id=\"famClashing\"');
        html += '<ul class="locus-results">';
        result.loci.forEach(l => {
            const cands = listed(l.candidates.map(c => `${escapeHtml(c.genotype)} <span>(${escapeHtml(withSign(c.percent))})</span>`));
            html += `<li><strong>${escapeHtml(labelled(locusLabel(l.locusKey)))}</strong> ${l.inconsistent ? MARKS.refused + ' ' + escapeHtml(uiText('fam_inconsistent')) : cands}${l.excuse ? ' <small class="fam-excuse">' + MARKS.info + ' ' + escapeHtml(uiText(l.excuse, { locus: locusLabel(l.locusKey) })) + '</small>' : ''}${l.hiddenPossible ? ' <small class="fam-pied-hidden">' + MARKS.info + ' ' + escapeHtml(uiText('fam_pied_hidden')) + '</small>' : ''}${l.priorSensitive ? ' <small title="' + escapeHtml(uiText('fam_prior_sensitive')) + '">' + MARKS.info + '</small>' : ''}</li>`;
        });
        html += '</ul>' + NOTATION_HTML;
        // 同じ注は、座位ごとに繰り返さず、1度だけ書く
        if (result.loci.some(l => l.priorSensitive)) html += `<p><small>${MARKS.info} ${escapeHtml(uiText('fam_prior_sensitive'))}</small></p>`;
        // 連鎖の相（ヘテロが2座位以上の組）: 家系図の父・母と子から推定した並べ方の確率（genetics.php の phasePosterior）
        Object.entries(result.linkage).forEach(([group, g]) => {
            const label = lociLabel(g.loci);
            const said = phaseEstimateText(g);
            // 推定は、対象に記録した相を使わない。記録した相があれば、推定と分けて並べる
            const text = g.recorded ? eachOf([`${uiText('phase_recorded')} ${g.recorded}`, ...(said ? [said] : [])]) : said || uiText('unknown');
            html += `<div class="fam-phase"><strong>${escapeHtml(labelled(withNote(uiText('phase'), label)))}</strong> ${escapeHtml(text)}</div>`;
        });
        // 決まらない座位を決める試し交配（genetics.php の generateTestBreedingProposals）
        if (result.testBreedings.length) {
            const fill = (key, x) => escapeHtml(uiText(key, { ...x.params, locus: locusLabel(x.loci[0]) }));
            // 羽数は座位ごとに違うことがある（ダークはパーブルーと連鎖する）。2座位をまとめた助言では、どちらの羽数かを名前で書く
            const chicks = x => eachOf(x.trials.map(t => { const text = uiText('tb_min_offspring', { n: t.minOffspring, p: t.chance }); return x.trials.length > 1 ? `${labelled(locusLabel(t.locus))} ${text}` : text; }));
            html += `<details class="fold fam-test-breeding"><summary>🧪 ${escapeHtml(withNote(uiText('test_breeding_proposal'), result.testBreedings.length))}</summary><ul>` + result.testBreedings.map(x => `<li><strong>${escapeHtml(labelled(eachOf(x.loci.map(l => locusLabel(l)))))}</strong> ${fill(x.recommendationKey, x)}<br><small>${escapeHtml(labelled(uiText('determination_by_offspring')))} ${withNote(fill(x.expectedResultKey, x), escapeHtml(chicks(x)))}${x.noteKeys.map(key => `<br>${MARKS.caution} ${fill(key, x)}`).join('')}</small></li>`).join('') + '</ul></details>';
        }
        if (result.lookless.length) html += `<p><small>${MARKS.info} ${escapeHtml(uiText('fam_no_colour', { names: listed(result.lookless.map(p => this._callAt(p))) }))}</small></p>`;
        // 推定の結果は記録に入らない: 登録済みの個体なら、記録する画面へ進める
        const target = this._birdAt(this.targetPosition);
        if (!this._demoMode && target?.dbId && BirdDB.getBird(target.dbId)) html += `<p class="fam-record">💡 ${escapeHtml(uiText('fam_record_result'))} <button type="button" class="btn btn-small btn-outline" id="recordResult" data-act="record" data-id="${escapeHtml(target.dbId)}">✏️ ${escapeHtml(uiText('edit'))}</button></p>`;
        return html + '</div>';
    },


    /** 名前を付けて保存する家系図の形。work: { data, targetPosition, familyMode } */
    _savedMap(work, name) { return { ...this.packed(work.data), name, savedAt: new Date().toISOString(), ...this._viewOf(work) }; },
    /** 一覧 maps の at 番目（無ければ -1）を、map に替える。無ければ足す */
    _putMap(maps, at, map) { if (at >= 0) maps[at] = map; else maps.push(map); },

    async saveSnapshot() {
        const typed = await customPrompt(uiText('save_name'), this.data.name || '');
        if (typed === null) return;
        const name = writtenText(typed);
        if (!name) { showToast(uiText('save_name'), 'error'); return this.saveSnapshot(); }   // 空のまま OK: 黙って閉じず、もう一度聞く
        // 書く直前の一覧に対して書く。聞いている間に別の窓で足された・替えられた家系図を、古い一覧で消さない
        let maps, same;
        for (let agreed = null; ; agreed = maps[same].savedAt || '') {
            maps = BirdDB.savedFamilyMaps(); same = maps.findIndex(m => m && nameKey(m.name) === nameKey(name));
            if (same < 0 || (maps[same].savedAt || '') === agreed) break;
            if (!await customConfirm(uiText('overwrite', { name }))) return;
        }
        const snapshot = this._savedMap(this, name);
        this._putMap(maps, same, snapshot);
        const no = BirdDB.storeFamilyMaps(maps);
        if (no) { showToast(uiText(no), 'error'); return; }
        this.data.name = name;
        this.data.savedAt = snapshot.savedAt;
        this.renderUI();   // 名前の表示を直す
        showToast(uiText('saved'), 'success');
    },

    async showLoadModal() {
        const maps = BirdDB.savedFamilyMaps();
        if (!maps.length) { showToast(uiText(BirdDB.mapsLock() || 'no_maps'), 'error'); return; }   // 読めなかったのに「無い」と言わない
        const pick = await customSelect(uiText('pick_map'), maps.map(m => ({ label: `${this._titleOf(m)}${m.savedAt ? ' - ' + localTime(new Date(m.savedAt)) : ''}` })), true);
        if (pick && pick.remove !== undefined) {
            // 保存した家系図を消す（家系図の分の保存容量を空ける）
            const gone = maps[pick.remove];
            if (await customConfirm(`${this._titleOf(gone)}\n${uiText('confirm_delete')}`)) {
                // 選んだ1枚だけを、いまの一覧から外す（聞いている間に別の窓で足された家系図は残す）
                const now = BirdDB.savedFamilyMaps(), at = now.findIndex(m => m && m.name === gone.name && m.savedAt === gone.savedAt);
                if (at >= 0) now.splice(at, 1);
                const no = at >= 0 ? BirdDB.storeFamilyMaps(now) : '';
                if (no) { showToast(uiText(no), 'error'); return; }
                const kept = at < 0 && now.some(m => m && m.name === gone.name);   // 聞いている間に、別の窓が同じ名前で保存し直した: 新しいほうは消さない
                showToast(kept ? uiText('map_kept', { name: this._titleOf(gone) }) : uiText('deleted'), kept ? 'info' : 'success');
            }
            if (BirdDB.savedFamilyMaps().length) await this.showLoadModal();
            return;
        }
        if (pick !== null && await this._mayReplace()) this.loadSnapshot(maps[pick]);
    },

    /** 名前で選んだ家系図そのものを開く（一覧の番号で引き直すと、別の窓で消されたときに隣の図が開く） */
    loadSnapshot(snapshot) {
        if (!snapshot) return;
        const wrong = this._whyUnreadable(snapshot);
        if (wrong) { showToast(wrong, 'error'); return; }
        this._open(snapshot, snapshot);
        this._followRecords();
        this.renderUI();
    },

    exportJSON() {
        const json = JSON.stringify({ ...this.data, mode: BirdDB.getMode(), ...this._viewOf(this) }, null, 2);
        saveJson(json, ['family_map', this._getCurrentMapDisplayName(), fileStamp()]);
    },

    /**
     * 現在のマップ表示名を取得
     * @returns {string} 表示名（名前がない場合は空文字）
     */
    _getCurrentMapDisplayName() {
        if (this.data.name) return this.data.name;
        return this.isDataEmpty() ? '' : uiText('unsaved_map');
    },

    /**
     * JSONインポートモーダルを表示
     */
    showImportModal() {
        const modal = document.getElementById('familyImportModal');
        document.getElementById('familyImportFile').value = '';
        openModal(modal);
    },

    /**
     * インポートモーダルを閉じる
     */
    closeImportModal() {
        Latest.end('familyImport');
        closeModal(document.getElementById('familyImportModal'));
    },

    /**
     * JSONファイルのインポートを実行
     */
    async executeImport() {
        const fileInput = document.getElementById('familyImportFile');

        if (!fileInput.files || fileInput.files.length === 0) {
            showToast(uiText('choose_file'), 'error');
            return;
        }

        const file = fileInput.files[0];
        if (Latest.now('familyImport')) return;   // 2度押し
        const mine = Latest.begin('familyImport'), closed = () => !Latest.is('familyImport', mine);   // 待つ間に窓を閉じたら、読み込まない

        try {
            const text = await readFileText(file, nameInJSON);
            if (text === null || closed()) return;
            const imported = JSON.parse(text);

            // 置き換える前に、画面に描けて計算に使えるかを調べる（以前は中身を替えてからエラーになり、画面と記録が食い違った）
            const told = text => Object.assign(new Error(text), { told: true });   // 利用者に見せる文。ほかの失敗（プログラムの英語）は、そのまま出さない
            const wrong = this._whyUnreadable(imported);
            if (wrong) throw told(wrong);
            const read = this._slotsOf(imported).length ? await whileAsking(this.readMap(imported)).catch(e => { throw told(askFailure(e)); }) : null;
            if (!read) throw told(uiText('import_invalid'));
            if (closed()) return;
            if (BirdDB.isMode(imported.mode) && imported.mode !== BirdDB.getMode() && !await customConfirm(uiText('fam_import_mode', { mode: uiText(imported.mode + '_mode') }))) return;   // 番号の指す個体が、いまの登録には居ない
            if (closed() || !await this._mayReplace() || closed()) return;

            // データをマージ（位置情報を復元）
            this._open({ ...read.map, name: read.map.name || file.name.replace(/\.json$/, ''), savedAt: read.map.savedAt }, this._viewOf(read.map));

            this.closeImportModal();
            this.renderUI();

            const notes = importNotes(read.notes);
            showToast([uiText('import_done'), ...notes].join('\n'), notes.length ? 'error' : 'success');
        } catch (e) {
            console.warn('[FamilyMap] import:', e);
            if (closed()) return;
            showToast(labelled(uiText('error'), e.told ? e.message : e instanceof DOMException ? uiText('file_unreadable') : uiText('import_invalid')), 'error');
        } finally { if (!closed()) Latest.end('familyImport'); }
    },

    /** 家系図1枚に置いてある個体と、その位置 [[個体, 位置], …] */
    _slotsOf(map) { return [...GenoData.ancestors().map(p => [map[p], p]), ...(map.offspring || []).map(b => [b, 'offspring'])].filter(([b]) => b); },
    /** 家系図の個体にあってよい欄: 家系図に置いた個体が持つ欄（mapBird）と、置いたあとに付く欄。登録の記録だけの欄（sire・dam・status など）は家系図が使わないので、書いてあれば知らせる。observed は羽色の、登録の記録での書き方 */
    get _BIRD_KEYS() { return [...Object.keys(BirdDB.mapBird({ id: '' })), 'editedHere', 'unread', 'position']; },

    /** 家系図1枚の最上位にあってよい欄: 図（familyOf）と、書き出した登録（mode）、作りかけを残した窓（window）、図のほかの見え方 */
    get _MAP_KEYS() { return [...Object.keys(BirdDB.familyOf()), 'mode', 'window', ...Object.keys(this._viewOf(this))]; },
    /** 図のほかの見え方。保存・書き出し・読み込みは、どれもこの欄を持つ（読むのは _readView） */
    _viewOf: ({ familyMode, targetPosition }) => ({ familyMode, targetPosition }),

    /** 子が、家系図に置ける数か（上限は正本の AgapornisLoci::MAX_OFFSPRING。家族推定も同じ数まで受け付ける）。多ければ断りの文 */
    _tooMany(n) { const max = GenoData.data().maxOffspring; return n > max ? uiText('max_children', { n: max }) : ''; },
    /** 家系図1枚の呼び方 */
    _titleOf: map => map.name || uiText('untitled'),
    /** 家系図1枚を画面に描けない理由（描けるなら ''）。ファイルから読むとき・控えの家系図を足すとき・開くとき */
    _whyUnreadable(map) {
        const shaped = isRecord(map) && (!map.offspring || Array.isArray(map.offspring)) && this._slotsOf(map).every(([b]) => BirdDB.isBird(b) && (b.editedHere === undefined || (Array.isArray(b.editedHere) && b.editedHere.every(k => typeof k === 'string'))));
        return shaped ? this._tooMany((map.offspring || []).length) : uiText('import_invalid');
    },

    /**
     * ファイル・控えの家系図1枚（_whyUnreadable が '' のもの）を読む。個体の読み方は、登録の取り込みと同じ（以前は家系図だけの読み方があり、羽色の文字・性別の無い父・世代数が、登録と違う意味になった）。
     * 答えは { map, notes }（知らせは登録の取り込みと同じ形・同じ文: BirdDB.noteOf）。つながらないときは例外
     */
    async readMap(raw) {
        const map = JSON.parse(JSON.stringify(raw)), read = [], notes = [];
        const unread = isRecord(map.name) || Array.isArray(map.name) || typeof map.name === 'boolean';   // 題になるのは、文字と数だけ
        map.name = unread ? '' : writtenText(map.name);
        const said = map.savedAt; map.savedAt = BirdDB.readTime(said) || null;
        const strange = [...(unread ? ['name'] : []), ...(said != null && said !== '' && !map.savedAt ? [`savedAt: ${brief(said)}`] : []), ...BirdDB.unusedOf(map, this._MAP_KEYS)];
        if (strange.length) notes.push({ id: null, kind: 'ignored', text: listed(strange) });
        this._slotsOf(map).filter(([b]) => !this._isRef(b)).forEach(([b, p]) => {
            const bird = b, unused = BirdDB.readFields(bird, this._BIRD_KEYS, GenoData.sexAt(p) || '');
            delete bird.position;   // 位置は、置いてある所が決める
            Object.keys(bird).filter(k => !this._BIRD_KEYS.includes(k)).forEach(k => { delete bird[k]; });   // 使わない欄は、図に残さない
            if (unused.length) notes.push(BirdDB.noteOf(bird, 'ignored', unused));
            read.push(Object.assign(bird, BirdDB.placed(bird)));   // 登録から置いた個体と同じ欄を持つ形
        });
        // 番号で置いた個体は、ここで直した欄だけを読む
        const parts = this._slotsOf(map).filter(([b]) => this._isRef(b)).map(([b]) => {
            const mine = this._EDITS.filter(k => (b.editedHere || []).includes(k)), unused = [...BirdDB.unusedOf(b, ['dbId', 'dbUpdated', 'editedHere', ...mine]), ...(b.editedHere || []).filter(k => !mine.includes(k)).map(k => `editedHere: ${brief(k)}`)], bird = { id: b.dbId, ...BirdDB.placed(Object.fromEntries(mine.map(k => [k, b[k]]))) };
            Object.keys(b).filter(k => !['dbId', 'dbUpdated'].includes(k)).forEach(k => { delete b[k]; });
            if (unused.length) notes.push(BirdDB.noteOf(BirdDB.recordOf(b.dbId) || bird, 'ignored', unused));
            if (!mine.length) { delete b.dbUpdated; return null; }
            read.push(bird);
            return () => Object.assign(b, this._mine({ ...bird, editedHere: mine }));
        }).filter(Boolean);
        notes.push(...await BirdDB.readGenes(read));
        parts.forEach(put => put());
        return { map, notes };
    },

    /** 図を開く。見え方（view）は _readView が読む。空の子（壊れた保存データ）は外し、見ている位置は同じ個体のまま */
    _open(map, view) {
        const kids = map.offspring || [], at = GenoData.childIndex(view.targetPosition ?? ''), kept = kids.map((b, i) => (b ? i : -1)).filter(i => i >= 0);
        this.data = BirdDB.familyOf(this.opened({ ...map, offspring: kids.filter(Boolean) }));
        const wrong = this._dropWrongSex();
        if (wrong.length) showToast(wrong.join('\n'), 'error');
        Object.assign(this, this._readView({ ...view, targetPosition: at === null ? view.targetPosition : GenoData.childPlace(kept.indexOf(at)) }, this.data));
    },
    /** 保存した家系図・作りかけの、図のほかの見え方（モード・見ている位置）。読めない値・居ない子の位置は既定にする */
    _readView({ familyMode, targetPosition }, map) {
        const at = GenoData.childIndex(targetPosition) !== null && !!this._birdAt(targetPosition, map) || GenoData.ancestors().includes(targetPosition);
        return { familyMode: Object.values(this._FAMILY_MODES).includes(familyMode) ? familyMode : this._FAMILY_MODES.PLAN, targetPosition: at ? targetPosition : null };
    },

    /**
     * サンプルテンプレートJSONをダウンロード
     */
    downloadTemplate() {
        // サンプルデータ（最小限の家系図）
        // ssot-data:begin ダウンロード用サンプル家系図（個体の記録。表記は scripts/ssot-literal-check が正本と照合する）
        const template = {
            name: uiText('tab_family'),
            sire: {
                observed: { baseColor: 'green' },
                genotype: { parblue: '+aq', ino: '++', dark: 'dd', opaline: '++', cinnamon: '++' }
            },
            dam: {
                observed: { baseColor: 'aqua' },
                genotype: { parblue: 'aqaq', ino: '+W', dark: 'dd', opaline: '+W', cinnamon: '+W' }
            },
            sire_sire: {
                observed: { baseColor: 'green' },
                genotype: { parblue: '++', ino: '++' }
            },
            sire_dam: {
                observed: { baseColor: 'aqua' },
                genotype: { parblue: 'aqaq', ino: '+W' }
            },
            offspring: [
                {
                    sex: 'male',
                    observed: { baseColor: 'aqua' },
                    genotype: { parblue: 'aqaq', ino: '++' }
                },
                {
                    sex: 'female',
                    observed: { baseColor: 'green' },
                    genotype: { parblue: '+aq', ino: '+W' }
                }
            ]
        };
        // ssot-data:end

        const sample = (b, p) => ({ ...b, name: this._getPositionLabel(p), genotype: GenoData.sampleGenotype(b.genotype) });   // 名前は、位置の呼び名
        const birds = { ...this._eachSlot(template, sample), offspring: template.offspring.map((b, i) => sample(b, GenoData.childPlace(i))) };
        const json = JSON.stringify(birds, null, 2);
        saveJson(json, ['family_map_template']);
    },

    /** その個体を位置 position に置けない理由の文: その位置の子孫か祖先の位置・子の欄に、もう居る。置くと、だれかが自分の祖先になる。置けるなら null */
    _checkCircularReference(position, bird, gone = {}) {
        const twice = this._alreadyIn(position, bird, gone), at = { ...gone, [position]: bird };
        if (twice) return twice;
        const was = new Set(this._loops({ ...gone, [position]: null }).map(b => b.id));
        return this._loopText(this._loops(at).filter(b => b.place === position || !was.has(b.id)), at);   // 前からある輪は、この個体のせいではない
    },
    /** いまの図の、ありえない並びの文（置いたあとに登録の血統が変わった・読み込んだファイル） */
    _oddTexts() {
        const of = (place, text) => text && labelled(this._callAt(place), text), loops = this._loops();   // 文の「この個体」が、どの個体か
        return [...new Set([...this._places().map(p => of(p, this._birdAt(p) && this._alreadyIn(p, this._birdAt(p)))), loops.length ? of(this._byDepth(loops).pop().place, this._loopText(loops)) : null].filter(Boolean))];
    },
    /**
     * 図の個体のうち、親をたどると自分に戻るもの。1羽の父・母は、図に書いてあればその個体（間の空いた位置は、登録の親か、だれか分からない1羽）、無ければ登録の親。
     * 以前は置いてある個体の先だけを登録でたどり、間の空いた位置を通る輪を断らなかった
     */
    _loops(at = {}) {
        const young = [...new Set([...this._childPlaces(), ...Object.keys(at)])].filter(p => GenoData.childIndex(p) !== null).map(place => [place, place in at ? at[place] : this._birdAt(place)]).filter(([, b]) => b)
            .map(([place, b]) => ({ place, sex: b.sex, pedigree: b.pedigree, id: b.dbId ? BirdDB.idNow(b.dbId) : BirdDB.PLACE + place }));
        const birds = [...this._placedBirds(at), ...young], { record, everyone } = BirdDB.numbering(), up = new Map(everyone().map(r => [r.id, r.pedigree])), number = {}, chart = new Map();
        birds.forEach(b => { const r = record(b); number[b.place] = r.id; if (!up.has(r.id)) up.set(r.id, r.pedigree); });
        (young.length ? young.map(b => number[b.place]) : [null]).forEach(root => {
            const node = { '': root };
            GenoData.ancestors().forEach(k => {   // 近い世代から並んでいる（ancestorPlaces）
                const [below, side] = GenoData.placeStep(k), child = node[below], said = number[k] || Object.keys(number).some(x => GenoData.isAbove(x, k)), key = child + '|' + side;
                node[k] = number[k] || up.get(child)?.[side] || (said ? BirdDB.PLACE + k : null);
                if (child && said) chart.set(key, [...(chart.get(key) || []), node[k]]);
            });
        });
        const parents = id => GenoData.parents().flatMap(side => chart.get(id + '|' + side) || [up.get(id)?.[side]]).filter(Boolean);
        return birds.filter(b => { const seen = new Set(parents(number[b.place])); for (const x of seen) parents(x).forEach(y => seen.add(y)); return seen.has(number[b.place]); });
    },
    /** 上の世代から並べたもの */
    _byDepth(found) { const depth = b => (GenoData.childIndex(b.place) !== null ? 0 : GenoData.placeDepth(b.place)); return [...found].sort((a, b) => depth(b) - depth(a)); },
    /** 輪に居る個体を言う文: いちばん上に置いてある個体が、いちばん下の個体の子孫 */
    _loopText(found, at = {}) {
        const [top] = found = this._byDepth(found);
        return top ? BirdDB.loopError(top.id, found.length > 1 ? found[found.length - 1].id : null, this._callAt(top.place, at[top.place] || this._birdAt(top.place))).error : null;   // 登録から消した個体も、図の呼び名で
    },
    /** その個体が、位置 position の子孫か祖先の位置・反対の性別の欄・子の欄に、もう居れば、その知らせの文 */
    _alreadyIn(position, bird, gone = {}) {
        // 登録から入れた個体は、置いた場所によらず番号で見分ける（この登録に居なくても。消した番号は、つないだ先の番号）
        const child = GenoData.childIndex(position) !== null, numbers = BirdDB.numbering(), ids = {}, of = (b, id, p) => (b?.dbId ? numbers.of(BirdDB.idNow(b.dbId)) : id && numbers.ancestor(id, p));
        // 手で入れた祖先は、血縁の計算（_placedBirds）と同じ見分け方
        this._placedBirds(child ? {} : { ...gone, [position]: bird }).filter(b => !String(b.id).startsWith(BirdDB.PLACE)).forEach(b => { ids[b.place] = of(b.place === position ? bird : this._birdAt(b.place), b.id, b.place); });
        this._childPlaces().filter(p => this._birdAt(p)?.dbId).forEach(p => { ids[p] = of(this._birdAt(p)); });
        if (child) ids[position] = of(bird);
        const linked = GenoData.ancestors()
            .filter(k => k !== position && (child || GenoData.isAbove(k, position) || GenoData.isAbove(position, k) || GenoData.sexAt(k) !== GenoData.sexAt(position)));
        // 同じ子を2度入れると、別の子として数えられて推定の確信度が上がる
        linked.push(...this._childPlaces().filter(p => p !== position));
        const found = ids[position] && linked.find(k => ids[k] === ids[position]);
        return found ? uiText('already_in', { pos: this._getPositionLabel(found) }) : null;
    },

    /** 子と、父か母が置いてある組 [子, 父, 母] の位置（at は位置 → 個体。居ない親もそのまま入れる） */
    _trios(at, extra = '') {
        const young = [...new Set([...this._childPlaces(), extra])].filter(p => GenoData.childIndex(p) !== null);
        return [...young.map(c => [c, 'sire', 'dam']), ...GenoData.ancestors().map(c => [c, ...GenoData.parents().map(side => GenoData.upPlace(c, side))]).filter(([, up]) => GenoData.ancestors().includes(up))].filter(([c, s, d]) => at(c) && (at(s) || at(d)));
    },

    /** 位置の組を familyConflicts に聞く。答えの文（text）は、出すときの名前で書く。名前の無い個体は、位置の名前で呼ぶ */
    async _contradictions(trios, others, at) {
        const now = p => at(p) && { ...at(p), id: p, ...this._named(p, at(p)) }, put = trio => trio.map(now);
        return (await familyConflicts(trios.map(put), others.map(put))).map(x => ({ ...x, text: () => conflictText(x, b => now(b.id)) }));
    },

    /** これから保存する個体を position に置いたとき、その親とも子とも成り立つか。成り立たなければ { text, possible: ありうる説明がつく }、聞けなければ { skipped: 失敗 }（親を後から入れても確かめる） */
    async checkGeneticConsistency(position, bird, gone = {}) {
        const at = p => (p === position ? bird : p in gone ? null : this._birdAt(p)), trios = this._trios(at, position), mine = trios.filter(t => t.includes(position));
        // 矛盾が1つでも説明のつかないものなら、個体は成り立たない。文は全部を出す（以前は最初の1つだけを見て、説明のつかない矛盾を断らなかった）
        try { const found = await this._contradictions(mine, trios.filter(t => !mine.includes(t)), at); return found.length ? { text: [MARKS.refused + ' ' + uiText('fam_inconsistent'), ...found.map(x => x.text())].join('\n'), possible: found.every(x => x.excuses.length) } : null; }
        catch (error) {
            console.error('Consistency check API error:', error);
            return { skipped: error };
        }
    },

    /** 登録・自動配置・ファイルから入れた親子の矛盾を、家系図の上に出す（記録そのものなので、断らずに知らせる） */
    // 最後に確かめた親子の並び（key）と、その答え（found）は Latest の 'conflicts'。描き直すたびに、同じことをサーバーに聞かない
    async showConflicts() {
        const at = p => this._birdAt(p), trios = this.readOnly ? [] : this._trios(at), key = JSON.stringify(trios.map(t => [t, t.map(p => at(p) && [at(p).sex, at(p).observed, at(p).genotype])]));
        const last = () => Latest.now('conflicts') || { key: '[]', found: [] }, show = () => { const el = document.getElementById('fmapConflicts'); if (el) el.innerHTML = last().found.length ? noticeBox('refused', escapeHtml(uiText('fam_inconsistent')), `<ul>${last().found.map(x => `<li>${escapeHtml(x.text())}</li>`).join('')}</ul>`) : ''; };
        if (key === last().key) return show();
        const mine = Latest.begin('conflicts', { key, found: [] });
        try { mine.found = await this._contradictions(trios, [], at); } catch (e) {   // 確かめられなかったことを言い、次に描くときに聞き直す
            if (!Latest.is('conflicts', mine)) return;
            mine.key = '';
            sayOnce(document.getElementById('fmapConflicts'), failureBox(e, 'trio_unchecked'));
            retryLater('trios', e, () => this.showConflicts());
            return;
        }
        if (Latest.is('conflicts', mine)) { retryLater('trios'); show(); }
    },
};

FamilyMap.data = BirdDB.familyOf();

document.addEventListener('DOMContentLoaded', () => { if (document.getElementById('familyMapContainer')) FamilyMap._init(); });

// 登録の側は家系図を知らない。消える個体の中身と、控えの家系図は、知らせを受けてここで受け取る
BirdDB.on('leaving', birds => FamilyMap._handOver(birds));
BirdDB.on('maps', maps => FamilyMap.addSaved(maps));
BirdDB.on('packing', maps => maps.map(m => (FamilyMap._whyUnreadable(m) ? m : JSON.parse(JSON.stringify(FamilyMap.packed(m))))));
