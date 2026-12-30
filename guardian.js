/**
 * 組の評価（近交係数・交配の可否・健康の規則）を画面に出す
 *
 * 計算は genetics.php の PairEvaluator にだけある（infer.php の action: pair）。
 * ここに置くのは、送る記録の用意と、返った符号・数値を画面の言語の文にすることだけ。
 */

// ============================================================
// HealthGuardian - 健康評価の文言と色（判定は genetics.php の PairEvaluator）
// ============================================================

const HealthGuardian = {
    // 重さの色・印・呼び名はここだけ（color は見出し、text は本文）。呼び名はこの4つだけ（以前は同じ重さを「危険」「繁殖非推奨」「交配禁止」「繁殖禁止レベル」と呼んでいた）。critical は禁止（canBreed が false）と同じ
    get RISK_LEVELS() {
        return {
            critical: { color: 'var(--risk-critical)', bg: 'var(--risk-critical-bg)', text: 'var(--risk-critical-text)', icon: '🚫', label: uiText('risk_critical') },
            high: { color: 'var(--risk-high)', bg: 'var(--risk-high-bg)', text: 'var(--risk-high-text)', icon: '⚠️', label: uiText('risk_high') },
            moderate: { color: 'var(--risk-moderate)', bg: 'var(--risk-moderate-bg)', text: 'var(--risk-moderate-text)', icon: '⚡', label: uiText('risk_moderate') },
            safe: { color: 'var(--risk-safe)', bg: 'var(--risk-safe-bg)', text: 'var(--risk-safe-text)', icon: '✓', label: uiText('risk_safe') }
        };
    },

    // v7.0: 翻訳対応サマリー
    _generateSummary(canBreed, riskLevel, blocks, warnings) {
        const { icon, label } = this.getRiskStyle(riskLevel), first = !canBreed ? blocks[0] : warnings.find(w => w.severity === 'high');
        return `${icon} ${riskLevel === 'safe' ? uiText('summary_safe') : label}${first ? `: ${first.message}` : ''}`;
    },

    getRiskStyle(level) { return this.RISK_LEVELS[level]; },
    /** 組ませない重さ（いちばん重いもの）の見た目 */
    barredStyle() { return this.getRiskStyle(GenoData.barred()); }
};

// グローバル公開
window.HealthGuardian = HealthGuardian;

// ============================================================
// PairJudge - 組の評価をサーバー（genetics.php の PairEvaluator）に聞き、答えの符号を画面の言葉にする
// ============================================================

const PairJudge = {
    /**
     * 2羽の近交係数・交配の可否・健康の評価。送るのは、2羽と祖先の番号（その場かぎりの通し番号）・性別・羽色・遺伝子型・血統欄・近親の世代数だけで、
     * 名前・コード・メモは送らない。つながらない・答えが読めないときは例外
     * plan: これから組ませるか（false は、もう起きた交配の記録）。around: 登録の記録の代わりに使う個体（家系図の上の祖先。FamilyMap.placedBirds）
     * @returns {Promise<{f: number, validation: Object, health: Object}>}
     */
    async ask(sire, dam, plan = true, around = []) {
        const answer = await askServer(JSON.stringify(this.request(sire, dam, plan, around)));
        return { f: answer.f, unrecorded: answer.unrecorded, halfRecorded: answer.halfRecorded, sharedParents: answer.sharedParents, ancestorF: answer.ancestorF, unsure: answer.unsure, validation: this._validation(answer.validation), health: this.healthText(answer.health),
            ifUnknown: answer.ifUnknown || [] };
    },

    /** 近交係数が拠っている仮定の断り [{id, text}]。組の評価を出すどの画面も、これを出す（以前は画面ごとに書いていて、配合結果は親が不明でも黙っていた） */
    kinshipNotes({ unrecorded, halfRecorded, sharedParents, ancestorF }, sire, dam) {
        const names = sides => () => sides.map(s => `${GenoData.sexMark(GenoData.sexAt(s))} ${birdTag({ sire, dam }[s]) || uiText(s)}`).join(', ');
        return [unrecorded.length && { id: 'Unrecorded', text: uiText('health_unrecorded').replace('{names}', names(unrecorded)) },
            halfRecorded.length && !sharedParents.length && { id: 'HalfRecorded', text: uiText('health_partly').replace('{names}', names(halfRecorded)) },
            sharedParents.length && { id: 'SharedParent', text: uiText('shared_parent_unknown') },
            ancestorF != null && { id: 'SharedAncestor', text: uiText('shared_ancestor_unknown').replace('{f}', GenoData.percentF(ancestorF)) }].filter(Boolean);
    },

    /** 「不明」の座位しだいで当てはまる注意の文。無ければ空 */
    unsureText({ ifUnknown }) {
        return ifUnknown.length ? `❓ ${uiText('health_if_unknown')}: ${ifUnknown.map(x => this._text(x).message).join(' / ')}` : '';
    },

    request(sire, dam, plan, around = []) {
        const { of, ancestor, pedigree, record, sideOf } = BirdDB.numbering();
        // 祖先: 血統欄に出てくる登録済みの個体を、たどれるだけ（同じ系統の続けがけを数えるので、性別・羽色・遺伝子型も送る）
        const found = new Map(), asked = new Set(), queue = [sire, dam].filter(b => b.id != null).map(b => [b.id, sideOf(b)]), placed = new Map(around.map(b => [b.id, b]));
        BirdDB.withSnapshot(() => {
            const left = new Map(BirdDB.leftBirds().map(b => [b.id, b])), line = b => Object.entries(b.pedigree || {}).filter(([, id]) => id).map(([k, id]) => [id, k]);
            [sire, dam].forEach(b => queue.push(...line(b)));
            while (queue.length) {
                const [id, k] = queue.pop(), n = ancestor(id, k);
                if (!n || asked.has(n)) continue;
                asked.add(n);
                const bird = placed.get(id) || BirdDB.getBird(id) || left.get(id);
                if (bird && !found.has(bird.id)) { found.set(bird.id, bird); queue.push(...line(bird)); }
            }
        });
        return { action: 'pair', plan, sire: record(sire), dam: record(dam), birds: [...found.values()].map(b => ({ ...record(b), pedigree: pedigree(b) || {} })) };
    },

    /** 可否の符号と近さの段階（kin） → { allowed, type, reason?, warning? } */
    _validation({ stop, type, rule, kin }) {
        const text = rule && uiText('bv_' + rule, { kin: kin && uiText('kin_' + kin) });
        return { stop, type, ...(stop ? { reason: text } : text ? { warning: '⚠️ ' + text } : {}) };
    },

    /** 健康の評価の符号 → 項目ごとの文 { message, detail, action } と、総合の見出し */
    healthText(h) {
        const items = list => list.map(x => ({ ...x, ...this._text(x) }));
        const blocks = items(h.blocks), warnings = items(h.warnings);
        return { ...h, blocks, warnings, riskStyle: HealthGuardian.getRiskStyle(h.riskLevel),
            summary: HealthGuardian._generateSummary(h.canBreed, h.riskLevel, blocks, warnings) };
    },

    /** 続けがけの系統の名前（INO・パリッド・ファロー） */
    lineageName(key) { return localName(GenoData.health().lineages[key].name); },

    /** 続けがけの上限を越えたときの重さの名前（札と同じ） */
    overLabel(key) { return HealthGuardian.getRiskStyle(GenoData.health().lineages[key].over).label; },

    /** 規則の符号 → 文。どの規則も、辞書の〈符号（と座位）〉_message・_detail・_action を引く。規則を足したら、辞書にその3つを足す（doc-check が確かめる） */
    _text(x) {
        const lineage = x.lineage && this.lineageName(x.lineage), key = x.rule + (x.locus ? `_${x.locus}` : '') + '_';
        const values = { ...x, f: GenoData.percentF(x.f), lineage, risk: x.lineage && this.overLabel(x.lineage), type: x.colour ? keyToLabel(x.colour) : lineage };
        // 色名だけを書くと、色違いの INO（ルチノーの代わりのクリーミノ）なら良いと読める
        return { message: uiText(key + 'message', values), detail: uiText(key + 'detail', values), action: uiText(key + 'action', values) + (x.colour ? ' — ' + uiText('ino_same_lineage', values) : '') };
    }
};
