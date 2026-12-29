/**
 * Agapornis Geno-Forge v7.0
 * 血統書生成（Pedigree Certificate Generator）
 * 
 * 整合性原理：
 * - 座位定義・色定義は genetics.php → index.php → JavaScript定数 から取得
 * - このファイルはレンダリングロジックのみを担当
 * - ハードコードされた遺伝情報は一切持たない
 * - 座位ごとの遺伝子型と確度は BirdDB.view（genetics.php の BirdRecord）の答え、学術表記は PEDIGREE_DATA（GenotypeEstimator::pedigreeData()）を使うだけにする
 *   （規則表 .claude/rule-lint.tsv の ped-geno-literal が、このファイルの遺伝子型リテラルを検査する）
 */

const PedigreeGenerator = {

    // ========================================
    // SSOT参照（index.php から注入される定数を使用）
    // ========================================
    
    /**
     * 座位一覧を取得（LOCI_MASTER から動的取得）
     */
    getLoci() {
        const data = this.data();
        if (data) return data.loci;
        if (typeof LOCI_MASTER !== 'undefined') return Object.keys(LOCI_MASTER);
        console.warn('PEDIGREE_DATA / LOCI_MASTER not defined');
        return [];
    },

    /**
     * 血統書用の遺伝情報（index.php が genetics.php から注入）
     */
    data() {
        return (typeof PEDIGREE_DATA !== 'undefined') ? PEDIGREE_DATA : null;
    },
    
    /** 遺伝子型の欄の記号の読み方。紙はこのアプリを使わない人の手にも渡る。変異の記号は、この血統書に出たものだけを書く */
    symbolKey(genotypes, lang) {
        const { symbols = {}, wild = [] } = this.data() || {};
        const used = [...new Set(genotypes.flatMap(g => g.split('/')))].filter(a => symbols[a]);
        return uiText('cert_symbol_key').replace('{wild}', wild.join(', ')) + (used.length ? ' ' + used.map(a => `${a} = ${symbols[a][lang] || symbols[a].en}`).join(', ') : '');
    },

    // ========================================
    // 学術形式変換（動的生成）
    // ========================================
    
    /**
     * 遺伝子型を学術形式に変換
     */
    toAcademicFormat(locusKey, alleles) {
        const data = this.data();
        if (!alleles) return '?';
        return (data && data.academic[alleles]) || alleles;
    },

    // ========================================
    // 確度計算
    // ========================================

    /**
     * 座位ごとの遺伝子型と確度。記録と見た目の突き合わせは genetics.php の BirdRecord が行う（先に BirdDB.views で聞いておく）
     */
    calculateLocusConfidences(bird) {
        const result = {}, rows = BirdDB.knownView(bird).certificate;
        for (const locus of this.getLoci()) {
            const [alleles, confidence, source] = rows[locus];
            result[locus] = {
                alleles,
                academic: this.toAcademicFormat(locus, alleles),
                confidence,
                source,
                display: this.formatConfidenceDisplay(confidence, source)
            };
        }
        return result;
    },

    /**
     * 確度表示フォーマット
     */
    formatConfidenceDisplay(confidence, source) {
        const T = window.T || {};
        if (source === 'phenotype') {
            if (confidence === 50) return uiText('two_possible');
            return uiText('confirmed_phenotype');
        }
        if (confidence === 100) {
            return uiText('confirmed');
        }
        if (source === 'look') return uiText('cert_look');   // 見た目に出ない個体が報告されている座位（ドミナントパイド）
        if (source === 'manual') return uiText('cert_recorded');   // 記録の写し。割合ではないので、数字は出さない
        if (confidence > 0) {
            return `${confidence}%`;
        }
        return uiText('unknown');
    },

    // ========================================
    // HTML生成
    // ========================================

    /** 日付と時刻。日付の書き方は、どの言語でも、ほかの画面と同じ 2024-03-15（言語に任せると、タイ語だけ仏暦になる） */
    localTime(d) { return `${localDate(d)} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`; },

    generateHTML(birdId, options = {}) {
        if (typeof BirdDB === 'undefined') {
            console.error('BirdDB not available');
            return null;
        }
        
        const bird = BirdDB.getBird(birdId);
        if (!bird || !BirdDB.knownView(bird)) return null;

        const generations = options.generations || 4;
        const ancestors = BirdDB.getAncestors ? BirdDB.getAncestors(birdId, generations) : null;
        const lang = LANG;
        const issueDate = localDate(new Date());
        const loci = this.getLoci();

        // 形質別確度を計算
        const locusConfidences = this.calculateLocusConfidences(bird);

        return `<!DOCTYPE html>
<html lang="${lang}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>${uiText('cert_title')} - ${escapeHtml(bird.name)}</title>
    <style>${this.getStyles()}</style>
</head>
<body>
    <div class="certificate">
        <header class="cert-header">
            <div class="logo">🦜</div>
            <h1>${uiText('cert_title')}</h1>
            <div class="subtitle">Agapornis ${APP_NAME} v${APP_VERSION}</div>
        </header>

        <section class="bird-info">
            <h3>${uiText('cert_basic_info')}</h3>
            <div class="info-grid">
                <div class="info-item">
                    <span class="info-label">${uiText('cert_name')}</span>
                    <span class="info-value">${escapeHtml(bird.name)}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('cert_code')}</span>
                    <span class="info-value">${escapeHtml(bird.code || '-')}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('sex')}</span>
                    <span class="info-value">${bird.sex === 'male' ? uiText('cert_male') : bird.sex === 'female' ? uiText('cert_female') : uiText('unknown')}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('cert_birth_date')}</span>
                    <span class="info-value">${escapeHtml(bird.birthDate || '-')}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('cert_phenotype')}</span>
                    <span class="info-value">${escapeHtml(this.colourOf(bird, lang) || '-')}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${uiText('lineage')}</span>
                    <span class="info-value">${escapeHtml(bird.lineage || '-')}</span>
                </div>
            </div>
        </section>

        <section class="genotype-section">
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
                        const lc = locusConfidences[locus] || { academic: '+/+', display: '?' };
                        const confClass = lc.confidence === 100 ? 'confirmed' : 
                                         lc.confidence >= 50 ? 'estimated' : 'unknown';
                        return `<tr class="${confClass}">
                            <td>${locusLabel(locus, lang)}</td>
                            <td class="mono">${escapeHtml(lc.academic)}</td>
                            <td class="confidence ${confClass}">${lc.display}</td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>
            <p class="symbol-key">${escapeHtml(this.symbolKey(loci.map(l => (locusConfidences[l] || {}).academic || ''), lang))}</p>
        </section>

        <section class="pedigree-section">
            <h3>${uiText('cert_pedigree_chart')} (${generations}${uiText('cert_generation_unit')})</h3>
            <div class="pedigree-tree">
                ${this.renderPedigreeTree(ancestors, generations, lang)}
            </div>
        </section>

        <section class="notes-section">
            <h3>${uiText('notes')}</h3>
            <p>${escapeHtml(bird.notes || uiText('cert_no_notes'))}</p>
        </section>

        <footer class="cert-footer">
            <div class="footer-grid">
                <div>${uiText('cert_issue_date')}: ${issueDate}</div>
                <div>${uiText('cert_generator')}: Agapornis ${APP_NAME} v${APP_VERSION}</div>
            </div>
            <div class="disclaimer">${uiText('cert_disclaimer')}</div>
        </footer>
    </div>
</body>
</html>`;
    },

    /** 羽色の名前。色のキーがあれば、いまの言語の名前。無ければ遺伝子型から作った名前か、記録に書かれた独自の名前 */
    colourOf(bird, lang) {
        return (bird.observed?.baseColor ? keyToLabel(bird.observed.baseColor) : BirdDB.phenotypeLabel(bird)) || '';
    },

    /**
     * 血統図レンダリング
     */
    renderPedigreeTree(tree, maxGen, lang) {
        if (!tree) return `<div class="no-data">${uiText('cert_no_ancestors')}</div>`;

        // 性別は枠の色だけでなく ♂♀ でも出す（白黒の印刷では色が同じ灰色になる）。祖先の性別は、父・母の位置で決まる
        const renderNode = (node, at, generation) => {
            const sex = generation ? (at % 2 ? 'female' : 'male') : (node?.bird || node)?.sex, mark = { male: '♂ ', female: '♀ ' }[sex] || '';
            if (!node || node.blank) return `<div class="pedigree-node empty">${mark}-</div>`;
            const data = node.bird || node;
            const name = data.name || uiText('unknown');
            const code = data.code || '';
            const pheno = this.colourOf(data, lang) || (data.unregistered ? uiText('cert_removed') : uiText('cert_no_colour'));   // 空白のままにしない
            const sexClass = ['male', 'female'].includes(data.sex) ? data.sex : '';   // 記録の文字を、そのまま HTML に入れない
            
            return `<div class="pedigree-node ${sexClass}">
                <div class="node-name">${mark}${escapeHtml(name)}</div>
                <div class="node-code">${escapeHtml(code)}</div>
                <div class="node-pheno">${escapeHtml(pheno)}</div>
            </div>`;
        };

        // 世代ごとの列。1列目が本鳥で、次の列は前の列の父・母を順に並べる（世代の数は画面の選択どおり。以前は5世代を選んでも4世代しか出なかった）
        const titles = [uiText('cert_subject'), uiText('parents'), uiText('grandparents'), uiText('great_grandparents'), uiText('cert_great_great_grandparents')];
        const columns = [[tree]];
        while (columns.length < Math.min(maxGen, titles.length)) columns.push(columns[columns.length - 1].flatMap(n => [n?.sire, n?.dam]));
        return `<div class="pedigree-${columns.length}gen">${columns.map((nodes, i) => `
            <div class="gen-col gen-${i}">
                <div class="gen-label">${titles[i]}</div>
                <div class="gen-nodes">${nodes.map((n, at) => renderNode(n, at, i)).join('')}</div>
            </div>`).join('')}
        </div>`;
    },

    // ========================================
    // ラベル・スタイル
    // ========================================

    getStyles() {
        return `
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Helvetica Neue', Arial, 'Hiragino Kaku Gothic ProN', sans-serif; background: #f0f4f8; padding: 20px; color: #1a202c; }
.certificate { max-width: 1000px; margin: 0 auto; background: #fff; border: 3px solid #2c5282; border-radius: 8px; padding: 30px; box-shadow: 0 4px 6px rgba(0,0,0,.1); }
.cert-header { text-align: center; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 2px solid #e2e8f0; }
.cert-header .logo { font-size: 48px; margin-bottom: 8px; }
.cert-header h1 { font-size: 24px; color: #2c5282; margin-bottom: 4px; }
.cert-header .subtitle { font-size: 12px; color: #4a5568; }
section { margin-bottom: 24px; }
section h3 { font-size: 14px; color: #2c5282; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; margin-bottom: 12px; }
.info-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
.info-item { display: flex; flex-direction: column; }
.info-label { font-size: 11px; color: #4a5568; margin-bottom: 2px; }
.info-value { font-size: 14px; font-weight: 600; }
.genotype-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.genotype-table th, .genotype-table td { padding: 8px 12px; text-align: left; border-bottom: 1px solid #e2e8f0; }
.genotype-table th { background: #f7fafc; font-weight: 600; color: #4a5568; }
.genotype-table .mono { font-family: 'Monaco', 'Consolas', monospace; font-size: 12px; }
.genotype-table tr.confirmed { background: #f0fff4; }
.genotype-table tr.estimated { background: #fffff0; }
.genotype-table tr.unknown { background: #fff5f5; }
.symbol-key { margin-top: 6px; font-size: 11px; line-height: 1.5; color: #4a5568; }
.confidence.confirmed { color: #276749; font-weight: 600; }
.confidence.estimated { color: #975a16; }
.confidence.unknown { color: #c53030; }
.pedigree-5gen, .pedigree-4gen, .pedigree-3gen { display: flex; justify-content: space-between; gap: 8px; overflow-x: auto; }
.gen-col { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 100px; }
.gen-label { font-size: 10px; color: #4a5568; text-align: center; margin-bottom: 4px; font-weight: 600; }
.gen-nodes { flex: 1; display: grid; grid-template-columns: minmax(0, 1fr); grid-auto-rows: 1fr; align-items: center; }
.pedigree-node { margin: 2px 0; padding: 6px 4px; border: 2px solid #cbd5e0; border-radius: 4px; text-align: center; background: #fff; min-height: 50px; display: flex; flex-direction: column; justify-content: center; }
.pedigree-node.male { border-color: #3182ce; background: #ebf8ff; }
.pedigree-node.female { border-color: #d53f8c; background: #fff5f7; }
.pedigree-node.empty { background: #f7fafc; color: #4a5568; border-style: dashed; }
.node-name { font-weight: 600; font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.node-code { font-size: 9px; color: #4a5568; font-family: monospace; }
.node-pheno { font-size: 9px; color: #4a5568; overflow-wrap: anywhere; }
.notes-section p { font-size: 13px; color: #4a5568; line-height: 1.6; white-space: pre-line; overflow-wrap: anywhere; }
.info-value { overflow-wrap: anywhere; }
.cert-footer { margin-top: 24px; padding-top: 16px; border-top: 2px solid #e2e8f0; text-align: center; }
.footer-grid { display: flex; justify-content: space-between; font-size: 12px; color: #4a5568; margin-bottom: 8px; }
.disclaimer { font-size: 10px; color: #4a5568; font-style: italic; }
.no-data { text-align: center; color: #4a5568; padding: 20px; }
@media screen and (max-width: 340px) {
  body .cert-header h1 { font-size: 14px; overflow-wrap: anywhere; }   /* 長い題（ドイツ語）も1語のまま入る大きさ */
  .genotype-table td, .genotype-table th { overflow-wrap: anywhere; }
}
@media screen and (max-width: 600px) {
  body { padding: 6px; }
  .certificate { padding: 14px 10px; border-width: 2px; }
  .cert-header h1 { font-size: 18px; }
  .info-grid { grid-template-columns: repeat(2, 1fr); }
  .info-value { overflow-wrap: anywhere; }
  .genotype-table { font-size: 12px; }
  .genotype-table th, .genotype-table td { padding: 6px; }
  .genotype-table th:first-child, .genotype-table td:first-child { word-break: keep-all; }
  .footer-grid { flex-direction: column; gap: 4px; }
  .pedigree-5gen .gen-nodes { grid-auto-rows: auto; align-content: start; }
}
@media print {
  body { background: #fff; padding: 0; }
  .certificate { border: 1px solid #000; box-shadow: none; padding: 12px 14px; }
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

    print(birdId, options = {}) {
        const html = this.generateHTML(birdId, options);
        if (!html) return;
        try {
            const win = window.open('', '_blank');
            if (!win) {   // 別の窓を開けない設定のとき: 画面に出ている血統書を印刷する
                document.querySelector('#pedigreePreview iframe').contentWindow.print();
                return;
            }
            win.document.write(html);
            win.document.close();
            win.onload = () => win.print();
        } catch (e) { console.error('print:', e); showToast(uiText('print_failed'), 'error'); }
    },

    downloadHTML(birdId, options = {}) {
        const html = this.generateHTML(birdId, options);
        if (!html) return;
        // v7.0: BirdDB存在チェック追加
        if (typeof BirdDB === 'undefined' || !BirdDB.getBird) {
            console.error('BirdDB not available');
            return;
        }
        const bird = BirdDB.getBird(birdId);
        if (!bird) return;
        const blob = new Blob([html], { type: 'text/html' });
        saveFile(blob, `pedigree_${bird.code || bird.name || 'bird'}.html`);
    }
};
