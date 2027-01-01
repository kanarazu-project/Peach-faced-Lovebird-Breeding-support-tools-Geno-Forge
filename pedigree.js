/**
 * Agapornis Geno-Forge
 * 血統書生成（Pedigree Certificate Generator）
 * 
 * 整合性原理：
 * - 座位定義・色定義は genetics.php から page_data.php が作る JavaScript 定数で受け取る
 * - このファイルはレンダリングロジックのみを担当
 * - ハードコードされた遺伝情報は一切持たない
 * - 座位ごとの遺伝子型と確度は BirdDB.view（genetics.php の BirdRecord）の答え、学術表記は PEDIGREE_DATA（GenotypeEstimator::pedigreeData()）を使うだけにする
 *   （scripts/ssot-literal-check が、このファイルの遺伝子型リテラルを検査する）
 */
'use strict';

const PedigreeGenerator = {

    // ========================================
    // SSOT参照（page_data.php が作る定数を使用）
    // ========================================
    
    /** 作った道具の名前と版（紙の題の下と、紙の終わり） */
    get _MADE_BY() { return `Agapornis ${APP_NAME} v${APP_VERSION}`; },

    /** 遺伝子型の欄の記号の読み方。紙はこのアプリを使わない人の手にも渡る。変異の記号は、この血統書に出たものだけを書く */
    _symbolKey(genotypes, lang) {
        const { symbols, wild } = PEDIGREE_DATA;
        const used = [...new Set(genotypes.flatMap(g => g.split('/')))].filter(a => symbols[a]);
        return uiText('cert_symbol_key', { wild: listed(wild) }) + (used.length ? ' ' + listed(used.map(a => `${a} = ${localName(symbols[a], lang)}`)) : '');
    },

    // ========================================
    // 学術形式変換（動的生成）
    // ========================================
    
    /**
     * 遺伝子型を学術形式に変換
     */
    _toAcademicFormat(alleles) {
        return alleles ? PEDIGREE_DATA.academic[alleles] || alleles : NONE.unknown;
    },

    // ========================================
    // 確度計算
    // ========================================

    /**
     * 座位ごとの遺伝子型と確度。記録と見た目の突き合わせは genetics.php の BirdRecord が行う（先に BirdDB.views で聞いておく）
     */
    _calculateLocusConfidences(bird) {
        const result = {}, rows = BirdDB.knownView(bird).certificate;
        for (const locus of GenoData.loci()) {
            const [alleles, standing] = rows[locus];
            result[locus] = {
                alleles,
                academic: this._toAcademicFormat(alleles),
                standing,
                display: uiText('cert_' + standing)   // 段階の名前と見せ方は genetics.php の CONFIDENCE。割合ではないので、数字は出さない
            };
        }
        return result;
    },

    // ========================================
    // HTML生成
    // ========================================

    generateHTML(birdId, generations) {
        const bird = BirdDB.getBird(birdId);
        if (!bird || !BirdDB.knownView(bird)) return null;

        const ancestors = BirdDB.getAncestors(birdId, generations), columns = this._columns(ancestors, generations);
        const lang = LANG;
        const issueDate = localDate(new Date());
        const loci = GenoData.loci();

        // 形質別確度を計算
        const locusConfidences = this._calculateLocusConfidences(bird);

        return `<!DOCTYPE html>
<html lang="${lang}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>${uiText('cert_title')} - ${escapeHtml(bird.name)}</title>
    <style>${this._getStyles()}</style>
</head>
<body>
    <div class="certificate">
        <header class="cert-header">
            <div class="logo">${APP_ICON}</div>
            <h1>${uiText('cert_title')}</h1>
            <div class="subtitle">${this._MADE_BY}</div>
        </header>

        <section>
            <h3>${uiText('cert_basic_info')}</h3>
            <div class="info-grid">
                <div class="info-item">
                    <span class="info-label">${uiText('name')}</span>
                    <span class="info-value">${escapeHtml(bird.name)}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('code')}</span>
                    <span class="info-value">${escapeHtml(bird.code || NONE.empty)}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('sex')}</span>
                    <span class="info-value">${GenoData.isSexed(bird.sex) ? `${GenoData.sexMark(bird.sex)} ${uiText(bird.sex)}` : uiText('unknown')}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('birth_date')}</span>
                    <span class="info-value">${escapeHtml(bird.birthDate || NONE.empty)}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('cert_phenotype')}</span>
                    <span class="info-value">${escapeHtml(this._colourText(bird))}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('lineage')}</span>
                    <span class="info-value">${escapeHtml(bird.lineage || NONE.empty)}</span>
                </div>
            </div>
        </section>

        <section>
            <h3>${uiText('cert_genotype_detail')}</h3>
            <table class="genotype-table">
                <thead>
                    <tr>
                        <th>${uiText('cert_locus')}</th>
                        <th>${uiText('cert_genotype')}</th>
                        <th>${uiText('cert_confidence')}</th>
                    </tr>
                </thead>
                <tbody>
                    ${loci.map(locus => {
                        const lc = locusConfidences[locus];
                        return `<tr class="certainty-${PEDIGREE_DATA.certainty[lc.standing]}">
                            <td>${locusLabel(locus, lang)}</td>
                            <td class="mono">${escapeHtml(lc.academic)}</td>
                            <td class="confidence">${lc.display}</td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>
            <p class="symbol-key">${escapeHtml(this._symbolKey(loci.map(l => locusConfidences[l].academic), lang))}</p>
        </section>

        <section class="pedigree-section">
            <h3>${withNote(uiText('cert_pedigree_chart'), uiText('n_generations', { n: columns.length }))}</h3>
            ${this._renderPedigreeTree(columns)}
        </section>

        <section class="notes-section">
            <h3>${uiText('notes')}</h3>
            <p>${escapeHtml(bird.notes || uiText('cert_no_notes'))}</p>
        </section>

        <footer class="cert-footer">
            <div class="footer-grid">
                <div>${labelled(uiText('cert_issue_date'), issueDate)}</div>
                <div>${labelled(uiText('cert_generator'), this._MADE_BY)}</div>
            </div>
            <div class="disclaimer">${uiText('cert_disclaimer')}</div>
        </footer>
    </div>
</body>
</html>`;
    },

    /** 世代ごとの列。1列目が本鳥で、次の列は前の列の父・母を順に並べる */
    _columns(tree, generations) {
        const columns = [[{ node: tree }]];
        while (columns.length < generations) columns.push(columns[columns.length - 1].flatMap(({ node }) => GenoData.parents().map(side => ({ side, node: node?.[side] }))));
        return columns;
    },

    /** 血統書に書く羽色。分からなければ、その理由を言葉で書く（本鳥の欄も、祖先の図も） */
    _colourText(bird) { return BirdDB.phenotypeLabel(bird) || uiText(bird.unregistered ? 'cert_removed' : 'cert_no_colour'); },
    /** 血統図 */
    _renderPedigreeTree(columns) {


        // 性別は枠の色だけでなく ♂♀ でも出す（白黒の印刷では色が同じ灰色になる）。祖先の性別は、父・母の位置で決まる
        const renderNode = ({ node, side }) => {
            const sex = side ? GenoData.sexAt(side) : (node?.bird || node)?.sex, mark = GenoData.isSexed(sex) ? GenoData.sexMark(sex) + ' ' : '';
            if (!node || node.blank) return `<div class="pedigree-node empty">${mark}${NONE.empty}</div>`;
            const data = node.bird || node;
            const name = data.name || uiText('unknown');
            const code = data.code || '';
            const pheno = this._colourText(data);
            
            return `<div class="pedigree-node ${GenoData.isSexed(sex) ? sex : ''}">
                <div class="node-name">${mark}${escapeHtml(name)}</div>
                <div class="node-code">${escapeHtml(code)}</div>
                <div class="node-pheno">${escapeHtml(pheno)}</div>
            </div>`;
        };

        return `<div class="pedigree-tree">${columns.map((nodes, i) => `
            <div class="gen-col gen-${i}">
                <div class="gen-label">${uiText(GENERATION_NAMES[i])}</div>
                <div class="gen-nodes">${nodes.map(renderNode).join('')}</div>
            </div>`).join('')}
        </div>`;
    },

    // ========================================
    // ラベル・スタイル
    // ========================================

    _getStyles() {
        return `
:root { --blue: #f0f4f8; --blue2: #1a202c; --white: #ffffff; --blue3: #2c5282; --black-10: rgba(0, 0, 0, 0.1); --blue4: #e2e8f0; --blue5: #4a5568; --blue6: #f7fafc; --green: #f0fff4; --yellow: #fffff0; --red: #fff5f5; --green2: #276749; --orange: #975a16; --red2: #c53030; --blue7: #cbd5e0; --blue8: #3182ce; --blue9: #ebf8ff; --pink: #d53f8c; --red3: #fff5f7; --black: #000000; }
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Helvetica Neue', Arial, 'Hiragino Kaku Gothic ProN', sans-serif; background: var(--blue); padding: 20px; color: var(--blue2); }
.certificate { max-width: 1000px; margin: 0 auto; background: var(--white); border: 3px solid var(--blue3); border-radius: 8px; padding: 30px; box-shadow: 0 4px 6px var(--black-10); }
.cert-header { text-align: center; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 2px solid var(--blue4); }
.cert-header .logo { font-size: 48px; margin-bottom: 8px; }
.cert-header h1 { font-size: 24px; color: var(--blue3); margin-bottom: 4px; }
.cert-header .subtitle { font-size: 12px; color: var(--blue5); }
section { margin-bottom: 24px; }
section h3 { font-size: 14px; color: var(--blue3); border-bottom: 1px solid var(--blue4); padding-bottom: 8px; margin-bottom: 12px; }
.info-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
.info-item { display: flex; flex-direction: column; }
.info-label { font-size: 11px; color: var(--blue5); margin-bottom: 2px; }
.info-value { font-size: 14px; font-weight: 600; }
.genotype-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.genotype-table th, .genotype-table td { padding: 8px 12px; text-align: left; border-bottom: 1px solid var(--blue4); }
.genotype-table th { background: var(--blue6); font-weight: 600; color: var(--blue5); }
.genotype-table .mono { font-family: 'Monaco', 'Consolas', monospace; font-size: 12px; }
.genotype-table .certainty-strong { background: var(--green); }
.genotype-table .certainty-partial { background: var(--yellow); }
.genotype-table .certainty-none { background: var(--red); }
.symbol-key { margin-top: 6px; font-size: 11px; line-height: 1.5; color: var(--blue5); }
.confidence { color: var(--orange); }
.certainty-strong .confidence { color: var(--green2); font-weight: 600; }
.certainty-none .confidence { color: var(--red2); }
.pedigree-tree { display: flex; justify-content: space-between; gap: 8px; overflow-x: auto; }
.gen-col { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 100px; }
.gen-label { font-size: 10px; color: var(--blue5); text-align: center; margin-bottom: 4px; font-weight: 600; }
.gen-nodes { flex: 1; display: grid; grid-template-columns: minmax(0, 1fr); grid-auto-rows: 1fr; align-items: center; }
.pedigree-node { margin: 2px 0; padding: 6px 4px; border: 2px solid var(--blue7); border-radius: 4px; text-align: center; background: var(--white); min-height: 50px; display: flex; flex-direction: column; justify-content: center; }
.pedigree-node.male { border-color: var(--blue8); background: var(--blue9); }
.pedigree-node.female { border-color: var(--pink); background: var(--red3); }
.pedigree-node.empty { background: var(--blue6); color: var(--blue5); border-style: dashed; }
.node-name { font-weight: 600; font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.node-code { font-size: 9px; color: var(--blue5); font-family: monospace; }
.node-pheno { font-size: 9px; color: var(--blue5); overflow-wrap: anywhere; }
.notes-section p { font-size: 13px; color: var(--blue5); line-height: 1.6; white-space: pre-line; overflow-wrap: anywhere; }
.info-value { overflow-wrap: anywhere; }
.cert-footer { margin-top: 24px; padding-top: 16px; border-top: 2px solid var(--blue4); text-align: center; }
.footer-grid { display: flex; justify-content: space-between; font-size: 12px; color: var(--blue5); margin-bottom: 8px; }
.disclaimer { font-size: 10px; color: var(--blue5); font-style: italic; }
@media screen and (max-width: 340px) {
  body .cert-header h1 { font-size: 14px; overflow-wrap: anywhere; }   /* 長い題（ドイツ語）も1語のまま入る大きさ */
  .genotype-table td, .genotype-table th { overflow-wrap: anywhere; }
}
@media screen and (max-width: 600px) {
  body { padding: 6px; }
  .certificate { padding: 14px 10px; border-width: 2px; }
  .cert-header h1 { font-size: 18px; }
  .info-grid { grid-template-columns: repeat(2, 1fr); }
  .genotype-table { font-size: 12px; }
  .genotype-table th, .genotype-table td { padding: 6px; }
  .genotype-table th:first-child, .genotype-table td:first-child { word-break: keep-all; }
  .footer-grid { flex-direction: column; gap: 4px; }
  .pedigree-tree:has(.gen-4) .gen-nodes { grid-auto-rows: auto; align-content: start; }
}
@media print {
  body { background: var(--white); padding: 0; }
  .certificate { border: 1px solid var(--black); box-shadow: none; padding: 12px 14px; }
  .pedigree-section, .cert-footer, .genotype-table tr, .pedigree-node { break-inside: avoid; }
  section { margin-bottom: 12px; }
  section h3 { break-after: avoid; padding-bottom: 4px; margin-bottom: 6px; }
  .cert-header { margin-bottom: 10px; padding-bottom: 6px; }
  .cert-header .logo { font-size: 26px; margin: 0; }
  .genotype-table th, .genotype-table td { padding: 2px 10px; }
  .pedigree-node { min-height: 0; padding: 1px 4px; margin: 1px 0; border-width: 1.5px; line-height: 1.15; }
  .node-name { white-space: normal; overflow-wrap: anywhere; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
  .notes-section { break-inside: avoid; }
  .cert-footer { break-before: avoid; margin-top: 8px; padding-top: 6px; }
}
`;
    },

    // ========================================
    // 出力メソッド
    // ========================================

    /** frame は、画面に出ている血統書の枠（別の窓を開けないときに、そこから印刷する） */
    print(birdId, generations, frame) {
        const html = this.generateHTML(birdId, generations);
        if (!html) return;
        try {
            const win = window.open('', '_blank');
            if (!win) {   // 別の窓を開けない設定のとき: 画面に出ている血統書を印刷する
                frame.contentWindow.print();
                return;
            }
            win.document.write(html);
            win.document.close();
            win.onload = () => win.print();
        } catch (e) { console.error('print:', e); showToast(uiText('print_failed'), 'error'); }
    },

    downloadHTML(birdId, generations) {
        const html = this.generateHTML(birdId, generations);
        if (!html) return;
        const bird = BirdDB.getBird(birdId);
        const blob = new Blob([html], { type: 'text/html' });
        saveFile(blob, ['pedigree', bird.code || bird.name || 'bird'], 'html');
    }
};
