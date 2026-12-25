/**
 * Agapornis Gene-Forge v7.0
 * 血統書生成（Pedigree Certificate Generator）
 * 
 * 整合性原理：
 * - 座位定義・色定義は genetics.php → index.php → JavaScript定数 から取得
 * - このファイルはレンダリングロジックのみを担当
 * - ハードコードされた遺伝情報は一切持たない
 * - 遺伝の判定（確信度・野生型・学術表記）は PEDIGREE_DATA（GenotypeEstimator::pedigreeData()）を引くだけにする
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
    
    /**
     * 座位のラベルを取得
     */
    getLocusLabel(locusKey, lang = 'ja') {
        if (typeof LOCI_MASTER !== 'undefined' && LOCI_MASTER[locusKey]) {
            const names = LOCI_MASTER[locusKey].name;
            return names[lang] || names['en'] || locusKey;
        }
        return locusKey;
    },
    
    /**
     * 座位が伴性遺伝かどうか
     */
    isSexLinked(locusKey) {
        const data = this.data();
        if (data) return data.sexLinked.includes(locusKey);
        if (typeof LOCI_MASTER !== 'undefined' && LOCI_MASTER[locusKey]) {
            return LOCI_MASTER[locusKey].sex_linked === true;
        }
        return false;
    },
    
    /**
     * 色名を取得（v7.3: keyToLabel対応）
     */
    getColorLabel(colorKey, lang = 'ja') {
        // v7.3: keyToLabel関数でローカライズ（動的変換対応）
        if (typeof keyToLabel === 'function') {
            return keyToLabel(colorKey);
        }
        if (typeof COLOR_MASTER !== 'undefined' && COLOR_MASTER[colorKey]) {
            return COLOR_MASTER[colorKey][lang] || COLOR_MASTER[colorKey]['en'] || colorKey;
        }
        if (typeof COLOR_LABELS !== 'undefined' && COLOR_LABELS[colorKey]) {
            return COLOR_LABELS[colorKey];
        }
        return colorKey;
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
     * 形質ごとの確度を計算
     */
    calculateLocusConfidences(bird) {
        const result = {};
        for (const locus of this.getLoci()) {
            const { alleles, confidence, source } = this.readLocus(bird, locus);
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
     * デフォルトアレル（野生型）
     */
    getDefaultAllele(locus, sex) {
        const wild = this.data()?.wild[locus];
        if (!wild) return '';
        return sex === 'female' ? wild.female : wild.male;
    },

    /**
     * 血統書に書く、その座位の遺伝子型と確度。記録（BirdDB.recordedGenotype。ハプロタイプにだけ書かれた値も読む）と見た目を突き合わせる:
     *   見た目から確定し、記録と同じか、記録が無い → その遺伝子型・見た目から確定
     *   記録がある（野生型は、「不明」の一覧を持つ記録のときだけ「確かめた野生型」）→ 記録の遺伝子型・80%。見た目と違うときも「確定」と書かない
     *   どちらも無い → 遺伝子型は空（? と書く。野生型で埋めない）。見た目で2通りまで絞れれば 50
     * 以前は座位の欄だけを読み、無ければ野生型で埋めていて、ルチノーのメスを「+/W・見た目から確定」と書いていた
     */
    readLocus(bird, locus) {
        const recorded = BirdDB.recordedGenotype(bird, locus), observed = bird.observed || {};
        const pheno = this.phenotypeConfidence(observed, locus, bird.sex);
        const known = this.knownGenotype(observed, locus, bird.sex);
        const definite = !!recorded && (!this.isWildType(locus, recorded) || !!BirdDB.unknownLoci(bird));
        if (known && (known === recorded || !definite)) return { alleles: known, confidence: 100, source: 'phenotype' };
        if (definite) return { alleles: recorded, confidence: 80, source: 'manual' };
        if (pheno > 0 && !known) return { alleles: '', confidence: pheno, source: 'phenotype' };
        return { alleles: recorded, confidence: 0, source: 'unknown' };
    },

    /** 見た目から確定する遺伝子型（確信度 100 のとき）。確定しなければ ''。表は PEDIGREE_DATA.known（genetics.php が作る） */
    knownGenotype(observed, locus, sex) {
        if (this.phenotypeConfidence(observed, locus, sex) !== 100) return '';
        const row = this.data().known[observed.baseColor] || {};
        const byDarkness = (row.darkness || {})[locus];
        if (byDarkness) return byDarkness[String(observed.darkness || '').toLowerCase()] || byDarkness.none;
        return (row[sex === 'female' ? 'female' : 'male'] || {})[locus] || this.getDefaultAllele(locus, sex);
    },

    /**
     * 野生型かどうか判定
     */
    isWildType(locus, alleles) {
        const wild = this.data()?.wild[locus];
        return !!wild && (alleles === wild.male || alleles === wild.female);
    },

    /**
     * 表現型だけから遺伝子型をどこまで確定できるか（100 確定 / 50 見た目が同じ2通り / 0 判別不能）
     * 判定は genetics.php GenotypeEstimator::phenotypeConfidence() が行い、結果を PEDIGREE_DATA.confidence に持つ。
     * ここでは色・性別・座位（と濃さ欄）で表を引くだけにする。
     */
    phenotypeConfidence(observed, locus, sex) {
        const data = this.data();
        const row = data ? data.confidence[observed.baseColor || ''] : null;
        if (!row) return 0;
        const byDarkness = row.darkness ? row.darkness[locus] : null;
        if (byDarkness) {
            const value = String(observed.darkness || '').toLowerCase();
            return (value in byDarkness) ? byDarkness[value] : byDarkness.none;
        }
        const idx = data.loci.indexOf(locus);
        const list = sex === 'female' ? row.female : row.male;
        return (idx >= 0 && list) ? list[idx] : 0;
    },

    /**
     * 確度表示フォーマット
     */
    formatConfidenceDisplay(confidence, source) {
        const T = window.T || {};
        if (source === 'phenotype') {
            if (confidence === 50) return T.two_possible || 'One of two';
            return T.confirmed_phenotype || '✓ Confirmed (phenotype)';
        }
        if (confidence === 100) {
            return T.confirmed || '✓ Confirmed';
        }
        if (confidence > 0) {
            return `${confidence}%`;
        }
        if (source === 'manual') {
            return T.manual_input || 'Manual input';
        }
        return T.unknown || '? Unknown';
    },

    // ========================================
    // HTML生成
    // ========================================

    /** 発行日。生年月日と同じ YYYY-MM-DD（以前は言語の書き方で、タイ語だけ仏暦になった）。端末の地域の日付 */
    localDate(d) {
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    },

    generateHTML(birdId, options = {}) {
        if (typeof BirdDB === 'undefined') {
            console.error('BirdDB not available');
            return null;
        }
        
        const bird = BirdDB.getBird(birdId);
        if (!bird) return null;

        const generations = options.generations || 4;
        const ancestors = BirdDB.getAncestors ? BirdDB.getAncestors(birdId, generations) : null;
        const lang = options.lang || (typeof LANG !== 'undefined' ? LANG : 'ja');
        const issueDate = this.localDate(new Date());
        const labels = this.getLabels(lang);
        const loci = this.getLoci();

        // 形質別確度を計算
        const locusConfidences = this.calculateLocusConfidences(bird);

        return `<!DOCTYPE html>
<html lang="${lang}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>${labels.title} - ${this.escapeHtml(bird.name)}</title>
    <style>${this.getStyles()}</style>
</head>
<body>
    <div class="certificate">
        <header class="cert-header">
            <div class="logo">🦜</div>
            <h1>${labels.title}</h1>
            <div class="subtitle">Agapornis Gene-Forge v${APP_VERSION}</div>
        </header>

        <section class="bird-info">
            <h3>${labels.basicInfo}</h3>
            <div class="info-grid">
                <div class="info-item">
                    <span class="info-label">${labels.name}</span>
                    <span class="info-value">${this.escapeHtml(bird.name)}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${labels.code}</span>
                    <span class="info-value">${this.escapeHtml(bird.code || bird.id || '-')}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${labels.sex}</span>
                    <span class="info-value">${bird.sex === 'male' ? labels.male : bird.sex === 'female' ? labels.female : labels.unknown}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${labels.birthDate}</span>
                    <span class="info-value">${this.escapeHtml(bird.birthDate || '-')}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${labels.phenotype}</span>
                    <span class="info-value">${this.escapeHtml(this.colourOf(bird, lang) || '-')}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">${labels.lineage}</span>
                    <span class="info-value">${this.escapeHtml(bird.lineage || '-')}</span>
                </div>
            </div>
        </section>

        <section class="genotype-section">
            <h3>${labels.genotypeDetail}</h3>
            <table class="genotype-table">
                <thead>
                    <tr>
                        <th>${labels.locus}</th>
                        <th>${labels.genotype}</th>
                        <th>${labels.confidence}</th>
                    </tr>
                </thead>
                <tbody>
                    ${loci.map(locus => {
                        const lc = locusConfidences[locus] || { academic: '+/+', display: '?' };
                        const confClass = lc.confidence === 100 ? 'confirmed' : 
                                         lc.confidence >= 50 ? 'estimated' : 'unknown';
                        return `<tr class="${confClass}">
                            <td>${this.getLocusLabel(locus, lang)}</td>
                            <td class="mono">${this.escapeHtml(lc.academic)}</td>
                            <td class="confidence ${confClass}">${lc.display}</td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>
        </section>

        <section class="pedigree-section">
            <h3>${labels.pedigreeChart} (${generations}${labels.generationUnit})</h3>
            <div class="pedigree-tree">
                ${this.renderPedigreeTree(ancestors, generations, labels, lang)}
            </div>
        </section>

        <section class="notes-section">
            <h3>${labels.notes}</h3>
            <p>${this.escapeHtml(bird.notes || labels.noNotes)}</p>
        </section>

        <footer class="cert-footer">
            <div class="footer-grid">
                <div>${labels.issueDate}: ${issueDate}</div>
                <div>${labels.generator}: Agapornis Gene-Forge v${APP_VERSION}</div>
            </div>
            <div class="disclaimer">${labels.disclaimer}</div>
        </footer>
    </div>
</body>
</html>`;
    },

    /** 羽色の名前。色のキーがあれば、いまの言語の名前（保存済みの phenotype は、登録したときの言語の名前） */
    colourOf(bird, lang) {
        return (bird.observed?.baseColor ? this.getColorLabel(bird.observed.baseColor, lang) : BirdDB.phenotypeLabel(bird)) || '';
    },

    /**
     * 血統図レンダリング
     */
    renderPedigreeTree(tree, maxGen, labels, lang) {
        if (!tree) return `<div class="no-data">${labels.noAncestors}</div>`;

        // 性別は枠の色だけでなく ♂♀ でも出す（白黒の印刷では色が同じ灰色になる）。祖先の性別は、父・母の位置で決まる
        const renderNode = (node, at, generation) => {
            const sex = generation ? (at % 2 ? 'female' : 'male') : (node?.bird || node)?.sex, mark = { male: '♂ ', female: '♀ ' }[sex] || '';
            if (!node || node.blank) return `<div class="pedigree-node empty">${mark}-</div>`;
            const data = node.bird || node;
            const name = data.name || labels.unknown;
            const code = data.code || data.id || '';
            const pheno = this.colourOf(data, lang);
            const sexClass = data.sex || '';
            
            return `<div class="pedigree-node ${sexClass}">
                <div class="node-name">${mark}${this.escapeHtml(name)}</div>
                <div class="node-code">${this.escapeHtml(code)}</div>
                <div class="node-pheno">${this.escapeHtml(pheno)}</div>
            </div>`;
        };

        // 世代ごとの列。1列目が本鳥で、次の列は前の列の父・母を順に並べる（世代の数は画面の選択どおり。以前は5世代を選んでも4世代しか出なかった）
        const titles = [labels.subject, labels.parents, labels.grandparents, labels.greatGrandparents, labels.greatGreatGrandparents];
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

    /** 血統書の文言。並びは LABEL_LANGS の11言語（画面と同じ言語で出す。以前は英語以外の9言語で、日本語の血統書が出ていた） */
    LABEL_LANGS: ['ja', 'en', 'de', 'fr', 'it', 'es', 'pt', 'nl', 'id', 'th', 'tl'],
    LABELS: {
        title: ['コザクラインコ血統証明書', 'Pedigree Certificate', 'Abstammungsnachweis', 'Certificat de pedigree', 'Certificato di pedigree', 'Certificado de pedigrí', 'Certificado de pedigree', 'Stamboomcertificaat', 'Sertifikat Silsilah', 'ใบรับรองพงศาวลี', 'Sertipiko ng Pedigree'],
        basicInfo: ['基本情報', 'Basic Information', 'Grunddaten', 'Informations générales', 'Informazioni di base', 'Información básica', 'Informações básicas', 'Basisgegevens', 'Informasi Dasar', 'ข้อมูลพื้นฐาน', 'Pangunahing Impormasyon'],
        name: ['個体名', 'Name', 'Name', 'Nom', 'Nome', 'Nombre', 'Nome', 'Naam', 'Nama', 'ชื่อ', 'Pangalan'],
        code: ['識別コード', 'ID Code', 'Kennung', 'Code d’identification', 'Codice identificativo', 'Código de identificación', 'Código de identificação', 'Identificatiecode', 'Kode Identitas', 'รหัสประจำตัว', 'Code ng pagkakakilanlan'],
        sex: ['性別', 'Sex', 'Geschlecht', 'Sexe', 'Sesso', 'Sexo', 'Sexo', 'Geslacht', 'Jenis Kelamin', 'เพศ', 'Kasarian'],
        male: ['♂ オス', '♂ Male', '♂ Männlich', '♂ Mâle', '♂ Maschio', '♂ Macho', '♂ Macho', '♂ Man', '♂ Jantan', '♂ ตัวผู้', '♂ Lalaki'],
        female: ['♀ メス', '♀ Female', '♀ Weiblich', '♀ Femelle', '♀ Femmina', '♀ Hembra', '♀ Fêmea', '♀ Pop', '♀ Betina', '♀ ตัวเมีย', '♀ Babae'],
        birthDate: ['生年月日', 'Birth Date', 'Geburtsdatum', 'Date de naissance', 'Data di nascita', 'Fecha de nacimiento', 'Data de nascimento', 'Geboortedatum', 'Tanggal Lahir', 'วันเกิด', 'Petsa ng kapanganakan'],
        phenotype: ['羽色', 'Colour', 'Farbe', 'Couleur', 'Colore', 'Color', 'Cor', 'Kleur', 'Warna', 'สีขน', 'Kulay'],
        lineage: ['系統', 'Lineage', 'Linie', 'Lignée', 'Linea', 'Línea', 'Linhagem', 'Lijn', 'Garis keturunan', 'สายพันธุ์', 'Lahi'],
        genotypeDetail: ['遺伝子型詳細', 'Genotype Details', 'Genotyp im Detail', 'Détail du génotype', 'Dettagli del genotipo', 'Detalle del genotipo', 'Detalhes do genótipo', 'Genotype in detail', 'Rincian Genotipe', 'รายละเอียดจีโนไทป์', 'Detalye ng genotype'],
        locus: ['座位', 'Locus', 'Locus', 'Locus', 'Locus', 'Locus', 'Locus', 'Locus', 'Lokus', 'โลคัส', 'Locus'],
        genotype: ['遺伝子型', 'Genotype', 'Genotyp', 'Génotype', 'Genotipo', 'Genotipo', 'Genótipo', 'Genotype', 'Genotipe', 'จีโนไทป์', 'Genotype'],
        confidence: ['確度', 'Confidence', 'Sicherheit', 'Fiabilité', 'Affidabilità', 'Confianza', 'Confiança', 'Zekerheid', 'Tingkat keyakinan', 'ความเชื่อมั่น', 'Katiyakan'],
        pedigreeChart: ['血統図', 'Pedigree Chart', 'Stammbaum', 'Arbre généalogique', 'Albero genealogico', 'Árbol genealógico', 'Árvore genealógica', 'Stamboom', 'Bagan Silsilah', 'แผนผังพงศาวลี', 'Tsart ng pedigree'],
        generationUnit: ['世代', ' generations', ' Generationen', ' générations', ' generazioni', ' generaciones', ' gerações', ' generaties', ' generasi', ' รุ่น', ' henerasyon'],
        subject: ['本鳥', 'Subject', 'Proband', 'Sujet', 'Soggetto', 'Sujeto', 'Indivíduo', 'Deze vogel', 'Subjek', 'นกตัวนี้', 'Ibong ito'],
        parents: ['両親', 'Parents', 'Eltern', 'Parents', 'Genitori', 'Padres', 'Pais', 'Ouders', 'Orang tua', 'พ่อแม่', 'Mga magulang'],
        grandparents: ['祖父母', 'Grandparents', 'Großeltern', 'Grands-parents', 'Nonni', 'Abuelos', 'Avós', 'Grootouders', 'Kakek-Nenek', 'ปู่ย่าตายาย', 'Mga lolo\'t lola'],
        greatGrandparents: ['曾祖父母', 'Great-Grandparents', 'Urgroßeltern', 'Arrière-grands-parents', 'Bisnonni', 'Bisabuelos', 'Bisavós', 'Overgrootouders', 'Buyut', 'ทวด', 'Mga lolo\'t lola sa tuhod'],
        greatGreatGrandparents: ['高祖父母', 'Great-Great-Grandparents', 'Ururgroßeltern', 'Arrière-arrière-grands-parents', 'Trisnonni', 'Tatarabuelos', 'Trisavós', 'Betovergrootouders', 'Canggah', 'เทียด', 'Mga lolo\'t lola sa talampakan'],
        notes: ['メモ', 'Notes', 'Notizen', 'Notes', 'Note', 'Notas', 'Notas', 'Notities', 'Catatan', 'หมายเหตุ', 'Mga tala'],
        noNotes: ['メモなし', 'No notes', 'Keine Notizen', 'Aucune note', 'Nessuna nota', 'Sin notas', 'Sem notas', 'Geen notities', 'Tidak ada catatan', 'ไม่มีหมายเหตุ', 'Walang tala'],
        noAncestors: ['祖先データなし', 'No ancestor data', 'Keine Vorfahren eingetragen', 'Aucun ancêtre enregistré', 'Nessun antenato registrato', 'Sin datos de ancestros', 'Sem dados de ancestrais', 'Geen voorouders bekend', 'Tidak ada data leluhur', 'ไม่มีข้อมูลบรรพบุรุษ', 'Walang datos ng ninuno'],
        issueDate: ['発行日', 'Issue Date', 'Ausstellungsdatum', 'Date d’émission', 'Data di emissione', 'Fecha de emisión', 'Data de emissão', 'Datum van uitgifte', 'Tanggal terbit', 'วันที่ออก', 'Petsa ng paglabas'],
        generator: ['発行元', 'Generated by', 'Erstellt mit', 'Généré par', 'Generato da', 'Generado por', 'Gerado por', 'Gemaakt met', 'Dibuat oleh', 'สร้างโดย', 'Ginawa ng'],
        disclaimer: ['この証明書は登録データに基づいて生成されています。遺伝情報には推定値が含まれる場合があります。', 'This certificate is generated from the recorded data. Genetic information may include estimates.', 'Dieser Nachweis beruht auf den eingetragenen Daten. Genetische Angaben können Schätzungen enthalten.', 'Ce certificat est généré à partir des données enregistrées. Les informations génétiques peuvent contenir des estimations.', 'Questo certificato è generato dai dati registrati. Le informazioni genetiche possono contenere stime.', 'Este certificado se genera a partir de los datos registrados. La información genética puede incluir estimaciones.', 'Este certificado é gerado a partir dos dados registados. As informações genéticas podem incluir estimativas.', 'Dit certificaat is gemaakt op basis van de ingevoerde gegevens. Genetische informatie kan schattingen bevatten.', 'Sertifikat ini dibuat dari data yang tercatat. Informasi genetik dapat memuat perkiraan.', 'ใบรับรองนี้สร้างจากข้อมูลที่บันทึกไว้ ข้อมูลทางพันธุกรรมอาจมีค่าประมาณรวมอยู่', 'Ginawa ang sertipikong ito mula sa naitalang datos. Maaaring may mga pagtataya sa impormasyong henetiko.'],
        unknown: ['不明', 'Unknown', 'Unbekannt', 'Inconnu', 'Sconosciuto', 'Desconocido', 'Desconhecido', 'Onbekend', 'Tidak diketahui', 'ไม่ทราบ', 'Hindi alam'],
    },

    getLabels(lang) {
        const i = this.LABEL_LANGS.indexOf(lang), at = i < 0 ? this.LABEL_LANGS.indexOf('en') : i;
        return Object.fromEntries(Object.entries(this.LABELS).map(([key, texts]) => [key, texts[at]]));
    },

    getStyles() {
        return `
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Helvetica Neue', Arial, 'Hiragino Kaku Gothic ProN', sans-serif; background: #f0f4f8; padding: 20px; color: #1a202c; }
.certificate { max-width: 1000px; margin: 0 auto; background: #fff; border: 3px solid #2c5282; border-radius: 8px; padding: 30px; box-shadow: 0 4px 6px rgba(0,0,0,.1); }
.cert-header { text-align: center; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 2px solid #e2e8f0; }
.cert-header .logo { font-size: 48px; margin-bottom: 8px; }
.cert-header h1 { font-size: 24px; color: #2c5282; margin-bottom: 4px; }
.cert-header .subtitle { font-size: 12px; color: #718096; }
section { margin-bottom: 24px; }
section h3 { font-size: 14px; color: #2c5282; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; margin-bottom: 12px; }
.info-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
.info-item { display: flex; flex-direction: column; }
.info-label { font-size: 11px; color: #718096; margin-bottom: 2px; }
.info-value { font-size: 14px; font-weight: 600; }
.genotype-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.genotype-table th, .genotype-table td { padding: 8px 12px; text-align: left; border-bottom: 1px solid #e2e8f0; }
.genotype-table th { background: #f7fafc; font-weight: 600; color: #4a5568; }
.genotype-table .mono { font-family: 'Monaco', 'Consolas', monospace; font-size: 12px; }
.genotype-table tr.confirmed { background: #f0fff4; }
.genotype-table tr.estimated { background: #fffff0; }
.genotype-table tr.unknown { background: #fff5f5; }
.confidence.confirmed { color: #276749; font-weight: 600; }
.confidence.estimated { color: #975a16; }
.confidence.unknown { color: #c53030; }
.pedigree-5gen, .pedigree-4gen, .pedigree-3gen { display: flex; justify-content: space-between; gap: 8px; overflow-x: auto; }
.gen-col { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 100px; }
.gen-label { font-size: 10px; color: #718096; text-align: center; margin-bottom: 4px; font-weight: 600; }
.gen-nodes { flex: 1; display: grid; grid-template-columns: minmax(0, 1fr); grid-auto-rows: 1fr; align-items: center; }
.pedigree-node { margin: 2px 0; padding: 6px 4px; border: 2px solid #cbd5e0; border-radius: 4px; text-align: center; background: #fff; min-height: 50px; display: flex; flex-direction: column; justify-content: center; }
.pedigree-node.male { border-color: #3182ce; background: #ebf8ff; }
.pedigree-node.female { border-color: #d53f8c; background: #fff5f7; }
.pedigree-node.empty { background: #f7fafc; color: #a0aec0; border-style: dashed; }
.node-name { font-weight: 600; font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.node-code { font-size: 9px; color: #4a5568; font-family: monospace; }
.node-pheno { font-size: 9px; color: #718096; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.notes-section p { font-size: 13px; color: #4a5568; line-height: 1.6; white-space: pre-line; overflow-wrap: anywhere; }
.info-value { overflow-wrap: anywhere; }
.cert-footer { margin-top: 24px; padding-top: 16px; border-top: 2px solid #e2e8f0; text-align: center; }
.footer-grid { display: flex; justify-content: space-between; font-size: 12px; color: #718096; margin-bottom: 8px; }
.disclaimer { font-size: 10px; color: #a0aec0; font-style: italic; }
.no-data { text-align: center; color: #a0aec0; padding: 20px; }
@media screen and (max-width: 340px) {
  .cert-header h1 { overflow-wrap: anywhere; }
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

    escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    },

    // ========================================
    // 出力メソッド
    // ========================================

    openInNewWindow(birdId, options = {}) {
        const html = this.generateHTML(birdId, options);
        if (!html) return;
        const win = window.open('', '_blank');
        win.document.write(html);
        win.document.close();
    },

    print(birdId, options = {}) {
        const html = this.generateHTML(birdId, options);
        if (!html) return;
        const win = window.open('', '_blank');
        if (!win) {   // 別の窓を開けない設定のとき: 画面に出ている血統書を印刷する
            document.querySelector('#pedigreePreview iframe')?.contentWindow.print();
            return;
        }
        win.document.write(html);
        win.document.close();
        win.onload = () => win.print();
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
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `pedigree_${bird.code || bird.id}.html`;
        a.click();
    }
};

// グローバル関数（後方互換）
function renderPedigree(birdId, generations = 3) {
    PedigreeGenerator.openInNewWindow(birdId, { generations });
}

function printPedigree() {
    const birdId = document.getElementById('pedigreePreview')?.dataset?.birdId;
    if (birdId) {
        const gen = document.querySelector('input[name="pedigreeGen"]:checked')?.value || 3;
        PedigreeGenerator.print(birdId, { generations: parseInt(gen) });
    }
}

function downloadPedigreeHTML() {
    const birdId = document.getElementById('pedigreePreview')?.dataset?.birdId;
    if (birdId) {
        const gen = document.querySelector('input[name="pedigreeGen"]:checked')?.value || 3;
        PedigreeGenerator.downloadHTML(birdId, { generations: parseInt(gen) });
    }
}
