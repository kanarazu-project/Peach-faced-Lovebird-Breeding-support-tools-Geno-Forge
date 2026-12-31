/**
 * 組の評価（近交係数・交配の可否・健康の規則）を画面に出す
 *
 * 計算は genetics.php の PairEvaluator にだけある（infer.php の action: pair）。
 * ここに置くのは、送る記録の用意と、返った符号・数値を画面の言語の文にすることだけ。
 */
'use strict';

// ============================================================
// HealthGuardian - 健康評価の文言と色（判定は genetics.php の PairEvaluator）
// ============================================================

const HealthGuardian = {
    /** 重さ → 印（PageData::MARKS）・呼び名（辞書の risk_重さ）・色（style.css の risk-重さ）。どの画面も、この重さの名前だけを使う */
    getRiskStyle(level) { return { icon: MARKS[level], label: uiText('risk_' + level), cls: 'risk-' + level }; },
    /** 組の注意の箱。どの画面も、同じ重さは同じ色・同じ印で出す。body は HTML */
    box(level, body, title = '', icon = '') {
        const style = this.getRiskStyle(level);
        return filledBox('risk', { level, icon: icon || style.icon, title: escapeHtml(title || style.label), body });
    },
    /** 組ませない重さ（いちばん重いもの）の見た目 */
    barredStyle() { return this.getRiskStyle(GenoData.barred()); }
};

// ============================================================
// PairJudge - 組の評価をサーバー（genetics.php の PairEvaluator）に聞き、答えの符号を画面の言葉にする
// ============================================================

const PairJudge = {
    /** 組の評価の1行の要約（いちばん重い項目） */
    _generateSummary(riskLevel, items) {
        const { icon, label } = HealthGuardian.getRiskStyle(riskLevel);
        return `${icon} ${items.length ? labelled(label, items[0].message) : uiText('summary_safe')}`;
    },

    /**
     * 2羽の近交係数・交配の可否・健康の評価。送る記録は BirdDB.kinRecords が作る（名前・コード・メモは入らない）。つながらない・答えが読めないときは例外
     * plan: これから組ませるか（false は、もう起きた交配の記録）。around: 登録の記録の代わりに使う個体（家系図の上の祖先。置いた祖先と子）
     * 答えは PairEvaluator::evaluate の形で、validation と health には画面の文を添える
     */
    async ask(sire, dam, plan = true, around = []) {
        const answer = await askServer(JSON.stringify(this.request(sire, dam, plan, around)));
        return { f: answer.f, clashing: answer.clashing, unrecorded: answer.unrecorded, halfRecorded: answer.halfRecorded, sharedParents: answer.sharedParents, ancestorF: answer.ancestorF, unsure: answer.unsure, validation: this._validation(answer.validation), health: this.healthText(answer.health),
            ifUnknown: answer.ifUnknown };
    },

    /** 組の評価に添える断り [{ id, text }]（印つき）: 近交係数が拠っている仮定と、「不明」の座位しだいの注意。組の評価を出すどの画面も、これを出す */
    notes(pair, sire, dam) {
        const unsure = this.unsureText(pair);
        return [...this.kinshipNotes(pair, sides => listed(sides.map(s => { const b = { sire, dam }[s]; return sexTag({ name: b.name || (b.code ? '' : uiText(s)), code: b.code, sex: GenoData.sexAt(s) }); }))), ...(unsure ? [{ id: 'IfUnknown', text: unsure }] : [])];
    },

    /** 断り（notes・kinshipNotes）を画面に出す。組の評価を出すどの画面も、これで出す。頭は、画面ごとの id の頭 */
    notesHtml(notes, prefix = '') { return notes.map(({ id, text }) => `<p${prefix && ` id="${prefix}${id}"`} class="kin-note">${escapeHtml(text)}</p>`).join(''); },

    /** 評価が拠っている記録と仮定の断り [{ id, text }]。組の評価も繁殖計画も、サーバーの答えの同じ欄を渡す。names は、その一覧の個体の名前 */
    kinshipNotes({ clashing, unrecorded, halfRecorded, sharedParents, ancestorF }, names) {
        return [clashing.length && { id: 'Clashing', text: uiText('note_clashing', { birds: names(clashing) }) },
            unrecorded.length && { id: 'Unrecorded', text: uiText('health_unrecorded', { names: names(unrecorded) }) },
            halfRecorded.length && { id: 'HalfRecorded', text: uiText('health_partly', { names: names(halfRecorded) }) },
            sharedParents.length && { id: 'SharedParent', text: uiText('shared_parent_unknown') },
            ancestorF != null && { id: 'SharedAncestor', text: uiText('shared_ancestor_unknown', { f: GenoData.percentF(ancestorF) }) }].filter(Boolean).map(n => ({ ...n, text: MARKS.caution + ' ' + n.text }));
    },

    /** 組の評価の箱。どの画面も、重さと見出しはここで決める: 確かめていない組（unsure）は、確かめたように見せず、その重さと見出しにする */
    box({ health, unsure }, body) {
        return unsure ? HealthGuardian.box(unsure.severity, body, uiText('health_' + unsure.rule), MARKS.info) : HealthGuardian.box(health.riskLevel, body);
    },

    /** 組の注意の要点（重さ・近交係数・項目の文）の箱。注意が無ければ空。more は、箱の中の続き（HTML） */
    brief(pair, more = '') {
        const { items } = pair.health;
        return items.length || pair.unsure ? this.box(pair, ` <small>F = ${withSign(GenoData.percentF(pair.f))}</small>${this.lines(items)}${more}`) : '';
    },

    /** 注意の一覧（_line の並び）。注意が無ければ空。more は、項目ごとの、行の中の続き（HTML） */
    lines(items, more = () => '') { return items.length ? `<ul class="risk-list">${items.map(x => this._line(x, more(x))).join('')}</ul>` : ''; },

    /** 注意1つの行。どの画面も、同じ重さは同じ色・同じ印で出す。more は、行の中の続き（HTML） */
    _line({ severity, message }, more = '') {
        const { icon, cls } = HealthGuardian.getRiskStyle(severity);
        return `<li class="${cls}"><span class="risk-text">${icon} ${escapeHtml(message)}</span>${more}</li>`;
    },

    /** 「不明」の座位しだいで当てはまる注意の文。無ければ空 */
    unsureText({ ifUnknown }) {
        return ifUnknown.length ? `${MARKS.unsure} ${labelled(uiText('health_if_unknown'), eachOf(ifUnknown.map(x => this._text(x).message)))}` : '';
    },

    request(sire, dam, plan, around = []) {
        const { ids, birds } = BirdDB.kinRecords([sire, dam], around), at = n => birds.find(b => b.id === n);
        return { action: 'pair', plan, sire: at(ids[0]), dam: at(ids[1]), birds };
    },

    /** 可否の符号と近さの段階（PairEvaluator::evaluate の validation） → 画面の文を添えたもの */
    _validation({ stop, type, rule, kin, severity }) {
        const text = rule && uiText('bv_' + rule, { kin: kin && GenoData.health().kin[kin].map(k => uiText('kin_' + k)).join(GenoData.data().joins.any) });
        return { stop, type, severity, ...(stop ? { reason: text } : text ? { warning: text } : {}) };
    },

    /** 健康の評価の符号 → 項目ごとの文 { message, detail, action } と、総合の見出し */
    healthText(h) {
        const items = h.items.map(x => ({ ...x, ...this._text(x) }));
        return { ...h, items, riskStyle: HealthGuardian.getRiskStyle(h.riskLevel), summary: this._generateSummary(h.riskLevel, items) };
    },

    /** 続けがけの系統の名前（INO・パリッド・ファロー） */
    lineageName(key) { return localName(GenoData.health().lineages[key].name); },

    /** 続けがけの上限を越えたときの重さの名前（札と同じ） */
    overLabel(key) { return HealthGuardian.getRiskStyle(GenoData.health().lineages[key].over).label; },

    /** 規則の符号 → 文。どの規則も、辞書の〈符号（と座位）〉_message・_detail・_action を引く。規則を足したら、辞書にその3つを足す（doc-check が確かめる） */
    _text(x) {
        const lineage = x.lineage && this.lineageName(x.lineage), key = x.rule + (x.locus ? `_${x.locus}` : '') + '_';
        const values = { ...x, ...(x.f == null ? {} : { f: GenoData.percentF(x.f) }), lineage, risk: x.lineage && this.overLabel(x.lineage), type: x.colour ? keyToLabel(x.colour) : lineage };
        // 色名だけを書くと、色違いの INO（ルチノーの代わりのクリーミノ）なら良いと読める
        return { message: uiText(key + 'message', values), detail: uiText(key + 'detail', values), action: uiText(key + 'action', values) + (x.colour ? ' — ' + uiText('ino_same_lineage', values) : '') };
    }
};
