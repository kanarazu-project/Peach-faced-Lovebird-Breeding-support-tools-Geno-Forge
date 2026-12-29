/**
 * FamilyMap V3.7 - 一族マップUI
 * Build: 2024-v675-ALBS-FIXED
 * v7.3.22: UI改善 - コマンド整理、デモ家系図セレクタ、モード制限
 */
if (typeof customConfirm === 'undefined') {
    window.customConfirm = function(msg) { return Promise.resolve(confirm(msg)); };
}

/**
 * v7.3.22: FamilyMap用多言語翻訳（家系図の画面の部品は11言語。無い言語は英語で出す）
 * T オブジェクトにないキーのフォールバック
 */
const FamilyMapI18n = {
    family_clear_section: {
        ja: '家系図のクリア', en: 'Clear Family Map', de: 'Stammbaum löschen', fr: 'Effacer l\'arbre',
        it: 'Cancella albero', es: 'Borrar árbol', pt: 'Limpar árvore', nl: 'Stamboom wissen',
        id: 'Hapus silsilah', th: 'ล้างผังครอบครัว', tl: 'Burahin ang family map'
    },
    family_clear_hint: {
        ja: 'すべてクリアして最初から', en: 'Clear all and start fresh', de: 'Alles löschen und neu beginnen', fr: 'Tout effacer et recommencer',
        it: 'Cancella tutto e ricomincia', es: 'Borrar todo y empezar de nuevo', pt: 'Limpar tudo e recomeçar', nl: 'Alles wissen en opnieuw beginnen',
        id: 'Hapus semua dan mulai lagi', th: 'ล้างทั้งหมดแล้วเริ่มใหม่', tl: 'Burahin lahat at magsimula muli'
    },
    family_sample_dl: {
        ja: 'JSONサンプルDL', en: 'Download JSON Sample', de: 'JSON-Vorlage herunterladen', fr: 'Télécharger modèle JSON',
        it: 'Scarica modello JSON', es: 'Descargar plantilla JSON', pt: 'Baixar modelo JSON', nl: 'JSON-voorbeeld downloaden',
        id: 'Unduh contoh JSON', th: 'ดาวน์โหลดตัวอย่าง JSON', tl: 'I-download ang halimbawang JSON'
    },
    family_more: {
        ja: 'その他', en: 'More', de: 'Mehr', fr: 'Plus',
        it: 'Altro', es: 'Más', pt: 'Mais', nl: 'Meer',
        id: 'Lainnya', th: 'เพิ่มเติม', tl: 'Iba pa'
    },
    family_add_child: {
        ja: '子を追加', en: 'Add chick', de: 'Jungvogel hinzufügen', fr: 'Ajouter un jeune',
        it: 'Aggiungi piccolo', es: 'Añadir cría', pt: 'Adicionar filhote', nl: 'Jong toevoegen',
        id: 'Tambah anakan', th: 'เพิ่มลูกนก', tl: 'Magdagdag ng inakay'
    },
    family_ancestors: {
        ja: '祖先（分かる範囲で）', en: 'Ancestors (as far as known)', de: 'Vorfahren (soweit bekannt)', fr: 'Ancêtres (si connus)',
        it: 'Antenati (se noti)', es: 'Ancestros (si se conocen)', pt: 'Ancestrais (se conhecidos)', nl: 'Voorouders (voor zover bekend)',
        id: 'Leluhur (sejauh diketahui)', th: 'บรรพบุรุษ (เท่าที่ทราบ)', tl: 'Mga ninuno (kung alam)'
    },
    family_filled: {
        ja: '入力済み', en: 'Entered', de: 'Eingetragen', fr: 'Renseignés',
        it: 'Inseriti', es: 'Introducidos', pt: 'Preenchidos', nl: 'Ingevuld',
        id: 'Terisi', th: 'กรอกแล้ว', tl: 'Nailagay'
    },
    demo_family_empty_c: {
        ja: '遺伝型が空の推論サンプル用一族(C)', en: 'Inference Sample (C) - Empty Genotypes', de: 'Inferenz-Probe (C) - Leere Genotypen',
        fr: 'Échantillon d\'inférence (C) - Génotypes vides', it: 'Campione inferenza (C) - Genotipi vuoti', es: 'Muestra inferencia (C) - Genotipos vacíos'
    },
    demo_family_known_a: {
        ja: '遺伝型が自明の一族(A)', en: 'Known Genotype Family (A)', de: 'Bekannter Genotyp Familie (A)',
        fr: 'Famille à génotype connu (A)', it: 'Famiglia genotipo noto (A)', es: 'Familia genotipo conocido (A)'
    },
    demo_family_known_b: {
        ja: '遺伝型が自明の一族(B)', en: 'Known Genotype Family (B)', de: 'Bekannter Genotyp Familie (B)',
        fr: 'Famille à génotype connu (B)', it: 'Famiglia genotipo noto (B)', es: 'Familia genotipo conocido (B)'
    },
    demo_family_select: {
        ja: 'デモ家系図を選択', en: 'Select Demo Family', de: 'Demo-Familie auswählen',
        fr: 'Sélectionner famille démo', it: 'Seleziona famiglia demo', es: 'Seleccionar familia demo'
    },
    demo_disabled: {
        ja: 'デモモードでは使用不可', en: 'Disabled in demo mode', de: 'Im Demo-Modus deaktiviert',
        fr: 'Désactivé en mode démo', it: 'Disabilitato in modalità demo', es: 'Deshabilitado en modo demo'
    },
    auto_populate: {
        ja: '自動配置', en: 'Auto Populate', de: 'Auto-Ausfüllen', fr: 'Remplissage auto',
        it: 'Auto-compilazione', es: 'Auto-rellenar', pt: 'Preenchimento automático', nl: 'Automatisch invullen',
        id: 'Isi otomatis', th: 'เติมอัตโนมัติ', tl: 'Awtomatikong punan'
    },
    auto_populate_hint: {
        ja: '子を1羽セットして実行→家系図を自動構築', en: 'Set 1 offspring, then run → auto-build pedigree', de: '1 Nachkommen setzen → Stammbaum automatisch erstellen', fr: 'Définir 1 descendant → construire arbre auto',
        it: 'Imposta 1 figlio → costruisci albero auto', es: 'Establecer 1 cría → construir árbol auto', pt: 'Defina 1 filhote → a árvore é montada automaticamente', nl: 'Zet 1 jong → stamboom wordt automatisch opgebouwd',
        id: 'Isi 1 anakan → silsilah dibuat otomatis', th: 'ใส่ลูกนก 1 ตัว → สร้างผังให้อัตโนมัติ', tl: 'Maglagay ng 1 inakay → awtomatikong bubuuin ang pedigree'
    },
    auto_populate_no_offspring: {
        ja: '先に、登録済みの個体を子に入れてください', en: 'First add a chick from your registered birds', de: 'Fügen Sie zuerst ein Jungtier aus Ihren erfassten Vögeln hinzu',
        fr: 'Ajoutez d’abord un jeune parmi vos oiseaux enregistrés', it: 'Aggiungi prima un piccolo dai tuoi uccelli registrati', es: 'Añada primero una cría de sus aves registradas'
    },
    auto_populate_no_pedigree: {
        ja: 'この個体にはpedigree情報がありません', en: 'This bird has no pedigree data', de: 'Dieser Vogel hat keine Stammbaumdaten',
        fr: 'Cet oiseau n\'a pas de données de pedigree', it: 'Questo uccello non ha dati di pedigree', es: 'Este pájaro no tiene datos de pedigrí'
    },
    auto_populate_success: {
        ja: '家系図を自動配置しました', en: 'Pedigree auto-populated', de: 'Stammbaum automatisch ausgefüllt',
        fr: 'Pedigree rempli automatiquement', it: 'Pedigree compilato automaticamente', es: 'Pedigrí auto-rellenado'
    }
};

/**
 * v7.3.22: 翻訳取得ヘルパー
 */
/** 家系図の画面の文言（11言語。並びは LANGS の順） */
const FamilyMapLangs = ['ja', 'en', 'de', 'fr', 'it', 'es', 'pt', 'nl', 'id', 'th', 'tl'];
Object.entries({
    fact_mode: ["事実モード", "Fact mode", "Faktenmodus", "Mode faits", "Modalità fatti", "Modo hechos", "Modo fatos", "Feitenmodus", "Mode fakta", "โหมดข้อเท็จจริง", "Mode ng katotohanan"],
    plan_mode: ["倫理計画モード", "Ethical planning mode", "Ethischer Planungsmodus", "Mode planification éthique", "Modalità pianificazione etica", "Modo planificación ética", "Modo planejamento ético", "Ethische planningsmodus", "Mode perencanaan etis", "โหมดวางแผนอย่างมีจริยธรรม", "Mode ng etikal na pagpaplano"],
    mode_toggle: ["押すとモードが替わります", "Press to switch mode", "Zum Umschalten drücken", "Appuyez pour changer de mode", "Premi per cambiare modalità", "Pulse para cambiar de modo", "Pressione para trocar de modo", "Druk om van modus te wisselen", "Tekan untuk mengganti mode", "กดเพื่อสลับโหมด", "Pindutin para magpalit ng mode"],
    fact_hint: ["遺伝推定は使えません。近親交配も記録できます", "No inference. Inbreeding can be recorded", "Keine Schätzung. Inzucht kann erfasst werden", "Sans inférence. La consanguinité peut être enregistrée", "Nessuna inferenza. La consanguineità è registrabile", "Sin inferencia. Se puede registrar la endogamia", "Sem inferência. A consanguinidade pode ser registrada", "Geen afleiding. Inteelt kan worden vastgelegd", "Tanpa inferensi. Inbreeding dapat dicatat", "อนุมานไม่ได้ แต่บันทึกการผสมเลือดชิดได้", "Walang inference. Maitatala ang inbreeding"],
    plan_hint: ["遺伝推定が使えます。近交係数{f}%未満だけ", "Inference available. Inbreeding below {f}% only", "Schätzung möglich. Nur Inzucht unter {f} %", "Inférence possible. Consanguinité inférieure à {f} % seulement", "Inferenza disponibile. Solo consanguineità sotto il {f}%", "Inferencia disponible. Solo endogamia inferior al {f} %", "Inferência disponível. Só consanguinidade abaixo de {f}%", "Afleiding mogelijk. Alleen inteelt onder {f}%", "Inferensi tersedia. Hanya inbreeding di bawah {f}%", "อนุมานได้ เฉพาะเลือดชิดต่ำกว่า {f}%", "May inference. Inbreeding na mababa sa {f}% lamang"],
    fact_no_infer: ["事実モードでは遺伝推定は利用できません", "Inference is not available in fact mode", "Im Faktenmodus ist keine Schätzung möglich", "L'inférence n'est pas disponible en mode faits", "L'inferenza non è disponibile in modalità fatti", "La inferencia no está disponible en modo hechos", "A inferência não está disponível no modo fatos", "Afleiding is niet beschikbaar in feitenmodus", "Inferensi tidak tersedia dalam mode fakta", "โหมดข้อเท็จจริงใช้การอนุมานไม่ได้", "Walang inference sa fact mode"],
    block_absolute: ["絶対禁止", "Absolutely prohibited", "Strikt verboten", "Strictement interdit", "Assolutamente vietato", "Totalmente prohibido", "Totalmente proibido", "Absoluut verboden", "Dilarang mutlak", "ห้ามเด็ดขาด", "Mahigpit na ipinagbabawal"],
    block_ethics: ["倫理基準違反", "Ethics violation", "Verstoß gegen ethische Regeln", "Contraire aux règles éthiques", "Violazione etica", "Infracción ética", "Violação ética", "In strijd met ethische regels", "Melanggar standar etika", "ผิดเกณฑ์จริยธรรม", "Labag sa pamantayang etikal"],
    fact_recordable: ["事実モードでは警告だけで、記録できます", "In fact mode this is a warning only and can be recorded", "Im Faktenmodus nur eine Warnung; Erfassung möglich", "En mode faits, simple avertissement : enregistrement possible", "In modalità fatti è solo un avviso: si può registrare", "En modo hechos es solo un aviso y se puede registrar", "No modo fatos é só um aviso e pode ser registrado", "In feitenmodus alleen een waarschuwing; vastleggen kan", "Dalam mode fakta ini hanya peringatan dan dapat dicatat", "ในโหมดข้อเท็จจริงเป็นเพียงคำเตือนและบันทึกได้", "Babala lamang ito sa fact mode at maaaring itala"],
    fact_continue: ["このまま記録しますか？", "Record it anyway?", "Trotzdem erfassen?", "Enregistrer quand même ?", "Registrare comunque?", "¿Registrar de todos modos?", "Registrar mesmo assim?", "Toch vastleggen?", "Tetap catat?", "บันทึกต่อไปหรือไม่?", "Itala pa rin?"],
    fixed: ["固定", "fixed", "fest", "fixe", "fisso", "fijo", "fixo", "vast", "tetap", "คงที่", "nakapirmi"],
    bird_input: ["個体情報入力", "Bird information", "Vogeldaten", "Informations sur l'oiseau", "Dati dell'uccello", "Datos del ave", "Dados da ave", "Vogelgegevens", "Informasi burung", "ข้อมูลนก", "Impormasyon ng ibon"],
    max_children: ["子は最大{n}羽までです", "Up to {n} offspring", "Höchstens {n} Junge", "{n} jeunes au maximum", "Massimo {n} piccoli", "Máximo {n} crías", "Máximo de {n} filhotes", "Maximaal {n} jongen", "Maksimal {n} anak", "ลูกนกได้ไม่เกิน {n} ตัว", "Hanggang {n} inakay lamang"],
    delete_one: ["{name}を家系図から外しますか？", "Remove {name} from the map?", "{name} aus dem Stammbaum entfernen?", "Retirer {name} de l'arbre ?", "Rimuovere {name} dall'albero?", "¿Quitar {name} del árbol?", "Remover {name} da árvore?", "{name} uit de stamboom verwijderen?", "Keluarkan {name} dari silsilah?", "นำ {name} ออกจากผังหรือไม่?", "Alisin si {name} sa family map?"],
    pick_bird: ["個体を選択", "Select a bird", "Vogel auswählen", "Choisir un oiseau", "Seleziona un uccello", "Seleccione un ave", "Selecione uma ave", "Kies een vogel", "Pilih burung", "เลือกนก", "Pumili ng ibon"],
    need_two: ["推論には、対象のほかに、親か子が少なくとも1羽必要です", "Inference needs the target and at least one parent or offspring", "Für die Schätzung braucht es das Ziel und mindestens einen Elternteil oder Nachkommen", "L'inférence demande la cible et au moins un parent ou un jeune", "Servono il bersaglio e almeno un genitore o un piccolo", "Se necesita el objetivo y al menos un padre o una cría", "É preciso o alvo e ao menos um pai ou filhote", "Nodig: het doeldier en minstens één ouder of jong", "Perlu target dan setidaknya satu induk atau anak", "ต้องมีตัวเป้าหมายและพ่อแม่หรือลูกอย่างน้อย 1 ตัว", "Kailangan ang target at kahit isang magulang o anak"],
    save_name: ["家系図の名前を入力してください", "Name this family map", "Name für den Stammbaum", "Nom de l'arbre", "Nome dell'albero", "Nombre del árbol", "Nome da árvore", "Naam voor de stamboom", "Nama silsilah", "ตั้งชื่อผังครอบครัว", "Pangalan ng family map"],
    saved: ["保存しました", "Saved", "Gespeichert", "Enregistré", "Salvato", "Guardado", "Salvo", "Opgeslagen", "Tersimpan", "บันทึกแล้ว", "Na-save"],
    overwrite: ["「{name}」は保存済みです。上書きしますか？", "\"{name}\" already exists. Overwrite it?", "„{name}“ existiert bereits. Überschreiben?", "« {name} » existe déjà. Remplacer ?", "\"{name}\" esiste già. Sovrascrivere?", "«{name}» ya existe. ¿Sobrescribir?", "\"{name}\" já existe. Substituir?", "\"{name}\" bestaat al. Overschrijven?", "\"{name}\" sudah ada. Timpa?", "มี \"{name}\" อยู่แล้ว เขียนทับหรือไม่?", "Mayroon nang \"{name}\". Palitan?"],
    no_maps: ["保存した家系図がありません", "No saved maps", "Keine gespeicherten Stammbäume", "Aucun arbre enregistré", "Nessun albero salvato", "No hay árboles guardados", "Nenhuma árvore salva", "Geen opgeslagen stambomen", "Tidak ada silsilah tersimpan", "ยังไม่มีผังที่บันทึกไว้", "Walang naka-save na map"],
    pick_map: ["読み込む家系図を選択", "Select a map to load", "Stammbaum zum Laden wählen", "Choisir l'arbre à charger", "Seleziona l'albero da caricare", "Seleccione el árbol", "Selecione a árvore", "Kies een stamboom", "Pilih silsilah untuk dimuat", "เลือกผังที่จะโหลด", "Pumili ng map na ilo-load"],
    untitled: ["無題", "Untitled", "Ohne Titel", "Sans titre", "Senza titolo", "Sin título", "Sem título", "Naamloos", "Tanpa judul", "ไม่มีชื่อ", "Walang pamagat"],
    unsaved_map: ["名前を付けて保存していない家系図", "Map not saved under a name", "Noch nicht benannter Stammbaum", "Arbre sans nom enregistré", "Albero non salvato con nome", "Árbol sin guardar con nombre", "Árvore ainda sem nome salvo", "Stamboom nog niet onder een naam opgeslagen", "Silsilah belum disimpan dengan nama", "ผังที่ยังไม่ได้ตั้งชื่อบันทึก", "Map na hindi pa naka-save"],
    replace_map: ["いまの家系図は保存していません。置き換えますか？", "The current map is not saved. Replace it?", "Der aktuelle Stammbaum ist nicht gespeichert. Ersetzen?", "L'arbre actuel n'est pas enregistré. Le remplacer ?", "L'albero attuale non è salvato. Sostituirlo?", "El árbol actual no está guardado. ¿Reemplazarlo?", "A árvore atual não foi salva. Substituir?", "De huidige stamboom is niet opgeslagen. Vervangen?", "Silsilah saat ini belum disimpan. Ganti?", "ผังปัจจุบันยังไม่ได้บันทึก แทนที่หรือไม่?", "Hindi pa naka-save ang kasalukuyang map. Palitan?"],
    import_title: ["家系図の読み込み", "Import family map", "Stammbaum importieren", "Importer un arbre", "Importa albero", "Importar árbol", "Importar árvore", "Stamboom importeren", "Impor silsilah", "นำเข้าผังครอบครัว", "Mag-import ng family map"],
    import_desc: ["書き出した JSON ファイルを選ぶと、いまの家系図と置き換えます。", "Choose an exported JSON file. It replaces the current map.", "Exportierte JSON-Datei wählen. Sie ersetzt den aktuellen Stammbaum.", "Choisissez un fichier JSON exporté. Il remplace l'arbre actuel.", "Scegli un file JSON esportato. Sostituisce l'albero attuale.", "Elija un archivo JSON exportado. Reemplaza el árbol actual.", "Escolha um arquivo JSON exportado. Ele substitui a árvore atual.", "Kies een geëxporteerd JSON-bestand. Het vervangt de huidige stamboom.", "Pilih file JSON hasil ekspor. File ini mengganti silsilah saat ini.", "เลือกไฟล์ JSON ที่ส่งออกไว้ ไฟล์จะแทนที่ผังปัจจุบัน", "Pumili ng na-export na JSON file. Papalitan nito ang kasalukuyang map."],
    import_file: ["JSONファイル", "JSON file", "JSON-Datei", "Fichier JSON", "File JSON", "Archivo JSON", "Arquivo JSON", "JSON-bestand", "File JSON", "ไฟล์ JSON", "JSON file"],
    import_sample: ["見本は「{more}」の中の「{sample}」にあります", "A sample is under \"{more}\" → \"{sample}\"", "Eine Vorlage gibt es unter „{more}“ → „{sample}“", "Un modèle se trouve sous « {more} » → « {sample} »", "Un modello è in \"{more}\" → \"{sample}\"", "Hay una plantilla en «{more}» → «{sample}»", "Há um modelo em \"{more}\" → \"{sample}\"", "Een voorbeeld staat onder \"{more}\" → \"{sample}\"", "Contoh ada di \"{more}\" → \"{sample}\"", "ดูตัวอย่างได้ที่ \"{more}\" → \"{sample}\"", "May halimbawa sa \"{more}\" → \"{sample}\""],
    choose_file: ["ファイルを選択してください", "Please choose a file", "Bitte eine Datei wählen", "Veuillez choisir un fichier", "Scegli un file", "Elija un archivo", "Escolha um arquivo", "Kies een bestand", "Pilih file", "โปรดเลือกไฟล์", "Pumili ng file"],
    import_done: ["読み込みました", "Imported", "Importiert", "Importé", "Importato", "Importado", "Importado", "Geïmporteerd", "Berhasil diimpor", "นำเข้าแล้ว", "Na-import"],
    already_in: ["この個体は、つながる位置（{pos}）にすでに入っています", "This bird is already placed at {pos} in the same line", "Dieser Vogel steht in derselben Linie bereits bei {pos}", "Cet oiseau figure déjà dans la même lignée : {pos}", "Questo uccello è già nella stessa linea: {pos}", "Esta ave ya está en la misma línea: {pos}", "Esta ave já está na mesma linha: {pos}", "Deze vogel staat al in dezelfde lijn: {pos}", "Burung ini sudah ada di garis yang sama: {pos}", "นกตัวนี้อยู่ในสายเดียวกันแล้ว: {pos}", "Nasa parehong linya na ang ibong ito: {pos}"],
    plan_view: ["繁殖計画の表示（編集はできません）", "Breeding plan view (read only)", "Zuchtplan-Ansicht (nur lesen)", "Vue du plan d'élevage (lecture seule)", "Vista del piano (sola lettura)", "Vista del plan (solo lectura)", "Visualização do plano (somente leitura)", "Fokplanweergave (alleen lezen)", "Tampilan rencana (hanya baca)", "มุมมองแผนการผสม (อ่านอย่างเดียว)", "Tingin sa plano (basahin lamang)"],
    back_to_edit: ["自分の家系図に戻る", "Back to my family map", "Zurück zu meinem Stammbaum", "Retour à mon arbre", "Torna al mio albero", "Volver a mi árbol", "Voltar à minha árvore", "Terug naar mijn stamboom", "Kembali ke silsilah saya", "กลับไปที่ผังของฉัน", "Bumalik sa aking family map"],
}).forEach(([key, texts]) => { FamilyMapI18n[key] = Object.fromEntries(FamilyMapLangs.map((l, i) => [l, texts[i]])); });
Object.entries({
    demo_family_empty_c: ["Amostra para inferência (C) - genótipos vazios", "Voorbeeld voor afleiding (C) - lege genotypen", "Contoh inferensi (C) - genotipe kosong", "ตัวอย่างสำหรับอนุมาน (C) - ไม่มีจีโนไทป์", "Halimbawa sa inference (C) - walang genotype"],
    demo_family_known_a: ["Família com genótipo conhecido (A)", "Familie met bekend genotype (A)", "Keluarga dengan genotipe diketahui (A)", "ครอบครัวที่ทราบจีโนไทป์ (A)", "Pamilyang alam ang genotype (A)"],
    demo_family_known_b: ["Família com genótipo conhecido (B)", "Familie met bekend genotype (B)", "Keluarga dengan genotipe diketahui (B)", "ครอบครัวที่ทราบจีโนไทป์ (B)", "Pamilyang alam ang genotype (B)"],
    demo_family_select: ["Família de demonstração", "Demofamilie", "Keluarga demo", "ครอบครัวตัวอย่าง", "Demo na pamilya"],
    demo_disabled: ["Indisponível no modo demo", "Niet beschikbaar in demomodus", "Tidak tersedia dalam mode demo", "ใช้ไม่ได้ในโหมดสาธิต", "Hindi available sa demo mode"],
    auto_populate_no_offspring: ["Coloque primeiro um filhote da sua lista de aves", "Plaats eerst een jong uit je vogellijst", "Masukkan dulu satu anak dari daftar burung", "โปรดใส่ลูกจากรายการนกก่อน", "Maglagay muna ng anak mula sa listahan ng ibon"],
    auto_populate_no_pedigree: ["Não há dados de pedigree para esta ave", "Geen stamboomgegevens voor deze vogel", "Tidak ada data silsilah untuk burung ini", "ไม่มีข้อมูลสายเลือดของนกตัวนี้", "Walang datos ng pedigree ang ibong ito"],
    auto_populate_success: ["Ancestrais preenchidos", "Voorouders ingevuld", "Leluhur telah diisi", "เติมบรรพบุรุษแล้ว", "Napunan ang mga ninuno"],
}).forEach(([key, texts]) => { Object.assign(FamilyMapI18n[key], Object.fromEntries(FamilyMapLangs.slice(6).map((l, i) => [l, texts[i]]))); });

function fmT(key) {
    const lang = (typeof LANG !== 'undefined') ? LANG : 'en';
    if (FamilyMapI18n[key]) {
        return FamilyMapI18n[key][lang] || FamilyMapI18n[key].en;
    }
    return uiText(key);
}

const FamilyMap = {
    /** デモの登録を見ているか。正本は BirdDB のモードで、ここには写しを持たない */
    get demoMode() { return BirdDB.getMode() === 'demo'; },
    familyMode: 'plan',
    readOnly: false,  // v7.3.18: Planner出力からの表示時は true
    currentDemoFamily: 'C',  // v7.3.22: 現在読み込んでいるデモ家系図 (A/B/C)
    FAMILY_MODES: { FACT: 'fact', PLAN: 'plan' },
    data: null,   // いまの家系図（emptyFamily の形）。このファイルの終わりで、空の家系図を入れる
    targetPosition: null,

    /**
     * UIに表示する色のキーリスト（よく使う色を厳選）
     * ラベルはCOLOR_MASTERから動的に取得（SSOT）
     */
    UI_COLOR_KEYS: [
        // グリーン系
        'green', 'darkgreen', 'olive',
        // アクア系
        'aqua', 'aqua_dark', 'aqua_olive',
        // ターコイズ系
        'turquoise', 'turquoise_dark',
        // シーグリーン系
        'seagreen', 'seagreen_dark',
        // バイオレット系（ダークグリーンに見える親の正体は、この色の子で決まる）
        'violet_aqua', 'violet_aqua_dark', 'violet_turquoise', 'violet_turquoise_dark', 'violet_seagreen', 'violet_seagreen_dark', 'violet_green',
        // INO系
        'lutino', 'creamino', 'pure_white', 'creamino_seagreen',
        // パリッド系
        'pallid_green', 'pallid_aqua', 'pallid_turquoise', 'pallid_seagreen',
        // シナモン系
        'cinnamon_green', 'cinnamon_aqua', 'cinnamon_turquoise', 'cinnamon_seagreen',
        // オパーリン系
        'opaline_green', 'opaline_aqua', 'opaline_turquoise', 'opaline_seagreen',
        // ファロー系
        'fallow_pale_green', 'fallow_pale_aqua',
        // パイド系
        'pied_rec_green', 'pied_rec_aqua', 'pied_rec_turquoise', 'pied_rec_seagreen',
    ],

    get baseColorOptions() {
        const isJa = (typeof LANG !== 'undefined' && LANG === 'ja');

        // COLOR_MASTERが定義されていない場合のフォールバック
        if (typeof COLOR_MASTER === 'undefined') {
            console.warn('[FamilyMap] COLOR_MASTER not defined, using empty options');
            return [];
        }

        const options = [];
        for (const key of this.UI_COLOR_KEYS) {
            const def = COLOR_MASTER[key];
            if (!def) {
                console.warn(`[FamilyMap] Color key "${key}" not found in COLOR_MASTER`);
                continue;
            }

            const category = def.category || 'other';
            options.push({
                value: key,
                label: keyToLabel(key),
                group: CATEGORY_LABELS[category] || category,
                eye: def.eye,
                category: category,
            });
        }

        return options;
    },

    /**
     * v7.3.14: COLOR_MASTERから色ラベルを取得（SSOT準拠、6言語対応）
     * baseColorOptionsに含まれない色も正しく表示できるようにする
     * COLOR_MASTERはja/enのみなので、非日本語はenをフォールバック
     */
    getColorLabel(colorKey) {
        if (!colorKey) return '?';
        const label = keyToLabel(colorKey);
        if (label && label !== colorKey) return label;

        // フォールバック: キーをそのまま返す（デバッグ用に明示）
        console.warn(`[FamilyMap] Unknown color key: ${colorKey}`);
        return colorKey;
    },

    get darknessOptions() {
        return [
            { value: 'unknown', label: T.dark_auto }, { value: 'none', label: T.dark_none },
            { value: 'sf', label: T.dark_sf }, { value: 'df', label: T.dark_df },
        ];
    },

    get eyeColorOptions() {
        return GenoData.data().eyes.map(eye => ({ value: eye, label: uiText('eye_' + eye) }));
    },

    init() {
        BirdDB.onChange(() => this.recordsChanged());
        BirdDB.onMode({ leave: () => this.leaveMode(), enter: () => this.enterMode() });
        if (!this._restoreWork() && this.demoMode && this.isDataEmpty() && BirdDB.getAllBirds().length) this.loadDemoPedigree();
        this.renderUI();
    },

    /** 作業中の家系図の控え { user: {...}, demo: {...} }。描くたびに残し、再読み込み・計算・言語の切り替え・モードの往復のあとに戻す */
    WORK_KEY: 'genoforge_family_work',

    /** 名前を付けて保存した（または読み込んだ）ときの中身。いまの中身と違えば、置き換える前に聞く */
    _clean: null,
    _kept: {},   // この窓が最後に読んだ・書いた控え。変えていなければ書かない（別の窓の作業を、開いただけの家系図で上書きしない）
    _bare(data) { return JSON.parse(JSON.stringify(data, (k, b) => (b?.dbId && !b.editedHere ? { dbId: b.dbId } : b))); },   // 登録の個体は番号だけを比べる（記録の変更は、家系図の変更ではない）
    _state() { return JSON.stringify([this._bare(this.data), this.targetPosition, this.familyMode, this.currentDemoFamily, this._clean]); },
    _core(data = this.data) {
        const { name, savedAt, ...birds } = this._bare(data);
        return JSON.stringify(Object.entries(birds).filter(([, b]) => b && (!Array.isArray(b) || b.length)).sort());
    },
    _isUnsaved() { return !this.demoMode && this._core() !== '[]' && this._core() !== this._clean; },
    async _mayReplace() { return !this._isUnsaved() || customConfirm(fmT('replace_map')); },

    // ── 保存する家系図の、登録の個体 ── 書くのは番号（dbId）だけ。中身は、開くたびに登録の記録から引く（写しを書くと、あとで直した記録と食い違う）。
    // 登録から消える・性別が替わるときは、その保存の直前に、最後の中身を家系図へ渡す（handOver。BirdDB._store が呼ぶ）
    _isRef(b) { return !!b?.dbId && Object.keys(b).length === 1; },
    _eachSlot(map, fn) {
        const out = { ...map };
        GenoData.ancestors().filter(p => out[p]).forEach(p => { out[p] = fn(out[p], p); });
        if (Array.isArray(out.offspring)) out.offspring = out.offspring.map(b => (b ? fn(b, 'offspring') : b));
        return out;
    },
    /** 登録の記録に従う個体なら、その記録。家系図の中だけで直した個体と、記録の性別が位置と合わない個体は null */
    _recordFor(b, p) {
        const record = b?.dbId && !b.editedHere && BirdDB.getBird(b.dbId);
        return record && !(p !== 'offspring' && ['male', 'female'].includes(record.sex) && record.sex !== this.getDefaultSex(p)) ? record : null;
    },
    /** 保存する形 */
    packed(map) { return BirdDB.withSnapshot(() => this._eachSlot(this.opened(map), (b, p) => (b.noRecord || (b = this._follow(b, p), this._recordFor(b, p)) ? { dbId: b.dbId } : b))); },
    /** 画面で使う形。登録を読めないときなど、引けない番号は、名前の無い個体として出し、番号は残す */
    opened(map) {
        return this._eachSlot(map, (b, p) => {
            if (!this._isRef(b)) return b;
            const record = BirdDB.getBird(b.dbId);
            return record ? this._fromRecord(record) : { id: b.dbId, dbId: b.dbId, dbUpdated: '', name: '', sex: p === 'offspring' ? 'unknown' : this.getDefaultSex(p), phenotype: {}, genotype: {}, pedigree: {}, fromDB: true, noRecord: true };
        });
    },
    /** 登録から消える（性別が替わる）個体の、最後の中身を、番号で置いてある家系図に書く（前に消えて戻った個体の、前の中身も替える）。書けなければ false */
    handOver(birds) {
        const last = new Map(birds.map(b => [b.dbId, b])), fits = (b, p) => b && (p === 'offspring' || b.sex === this.getDefaultSex(p) || !['male', 'female'].includes(b.sex)), give = map => (map && typeof map === 'object' ? this._eachSlot(map, (b, p) => (b?.dbId && !b.editedHere && (this._isRef(b) || fits(last.get(b.dbId), p)) && last.get(b.dbId)) || b) : map);
        const rewrite = (key, change) => {
            const raw = localStorage.getItem(key);
            if (!raw || !birds.some(b => raw.includes(b.dbId))) return;
            let all;
            try { all = JSON.parse(raw); } catch (e) { return; }   // 読めない家系図は、開くときに知らせる
            const now = JSON.stringify(change(all));
            if (now === raw) return;
            localStorage.setItem(key, now);
            const mode = BirdDB.getMode();
            if (key === this.WORK_KEY && this._seen === JSON.stringify(JSON.parse(raw)[mode])) this._seen = JSON.stringify(JSON.parse(now)[mode]);
        };
        try {
            rewrite('familyMaps', maps => (Array.isArray(maps) ? maps.map(give) : maps));
            rewrite(this.WORK_KEY, all => Object.fromEntries(Object.entries(all || {}).map(([mode, work]) => [mode, work?.data ? { ...work, data: give(work.data) } : work])));
            return true;
        } catch (e) { console.warn('[FamilyMap] last records not written:', e.message); return false; }
    },

    /**
     * 作業中の家系図の持ち主は、この窓（sessionStorage。写せなければ、このページの変数）。モードの往復・読み込み直し・計算のあとは、ここから戻す。
     * localStorage の控えは、次に開く窓が続きから始めるためのもの（以前はこれが1つだけの置き場所で、モードを往復すると、別の窓の家系図に入れ替わった）
     */
    _own: {},
    _keepOwn(mode, work) {
        const text = JSON.stringify({ ...work, data: this.data });
        if (this._own[mode] === text) return;
        this._own[mode] = text;
        try { sessionStorage.setItem(this.WORK_KEY, JSON.stringify({ ...JSON.parse(sessionStorage.getItem(this.WORK_KEY) || '{}'), [mode]: text })); }
        catch (e) { console.warn('[FamilyMap] work not kept in this tab:', e.message); try { sessionStorage.removeItem(this.WORK_KEY); } catch (e2) { /* 読めもしない: このページの変数だけで持つ */ } }   // 前の版の作業を残さない
    },
    _ownWork(mode) {
        try { return JSON.parse(this._own[mode] || JSON.parse(sessionStorage.getItem(this.WORK_KEY) || '{}')[mode] || 'null'); } catch (e) { return null; }
    },

    _held: {},   // 保存容量がいっぱいで書けなかった控え。このページを開いている間だけ残す（以前は、計画を見て戻る・モードの往復で、作業が消えた）
    _keepWork() {
        if (this.readOnly) return;   // 繁殖計画の表示は、利用者の家系図ではない
        const mode = BirdDB.getMode(), work = { version: BirdDB.VERSION, data: this.packed(this.data), targetPosition: this.targetPosition,
            familyMode: this.familyMode, demoFamily: this.currentDemoFamily, clean: this._clean, window: this._windowMark, opened: this._openedAt };
        this._keepOwn(mode, work);
        try {
            const now = this._state();
            if (this._kept[mode] === now || (this._kept[mode] === undefined && this._core() === '[]')) { this._kept[mode] = now; return; }
            let all;
            if (BirdDB.lockReason(this.WORK_KEY)) throw new Error(BirdDB.lockReason(this.WORK_KEY));   // 別の窓が、新しい版のアプリで開いている
            const raw = localStorage.getItem(this.WORK_KEY);   // 読むこと自体が失敗したら、下の「書けなかった」へ（もう一方のモードの作業を消さない）
            try { all = JSON.parse(raw || '{}') || {}; } catch (e) { all = {}; }
            // 別の窓の控えと、いまだけ中身が同じ: 上書きしない（上書きすると、この窓がこのあと変わったときに、別の窓の作りかけがどこにも残らない）
            const other = all[mode];
            if (mode === 'user' && other?.data && other.window !== this._windowMark && JSON.stringify(other) !== this._seen && this._core(other.data) === this._core()) { this._kept[mode] = now; delete this._held[mode]; return; }
            if (mode === 'user') this._keepOther(other);
            all[mode] = work;
            localStorage.setItem(this.WORK_KEY, JSON.stringify(all));
            this._seen = JSON.stringify(work);
            this._kept[mode] = now;
            delete this._held[mode]; this._warnedFull = false;
        } catch (e) {
            this._held[mode] = work;
            console.warn('[FamilyMap] work not kept:', e.message);
            if (!this._warnedFull && typeof showToast === 'function') { this._warnedFull = true; showToast(uiText(BirdDB.lockReason(this.WORK_KEY) || 'storage_full'), 'error'); }
        }
    },

    _openedAt: new Date().toISOString(),
    _windowMark: `${Date.now()}_${Math.random().toString(36).slice(2, 11)}`,   // この窓の印
    _seen: undefined,   // この窓が最後に読んだ・書いた、自分の家系図の控え（文字列）
    /**
     * 控えが、この窓の知らないものに替わっている（別の窓で家系図を作っている）: 上書きすると、その作りかけが消える。
     * 名前を付けて保存した家系図に移してから書く（同じ窓の分は、同じ名前に上書きする）
     */
    _keepOther(other) {
        if (!other?.data || JSON.stringify(other) === this._seen || !Array.isArray(other.data.offspring)) return;
        const core = this._core(other.data);
        if (core === '[]' || core === other.clean || core === this._core()) return;
        const maps = BirdDB.savedFamilyMaps(), at = maps.findIndex(m => m && other.window && m.window === other.window), title = fmT('fam_other_window').replace('{time}', PedigreeGenerator.localTime(new Date(other.opened || Date.now())));
        let name = at >= 0 ? maps[at].name : title;
        for (let n = 2; at < 0 && maps.some(m => m && m.name === name); n++) name = `${title} (${n})`;
        const map = { ...other.data, name, window: other.window, savedAt: new Date().toISOString(), targetPosition: other.targetPosition, familyMode: other.familyMode };
        if (at >= 0) maps[at] = map; else maps.push(map);
        if (!BirdDB.storeFamilyMaps(maps)) throw new Error('storage full');   // 移せなければ上書きしない
        if (at < 0) showToast(fmT('fam_other_kept').replace('{name}', () => name), 'info');
    },

    /** 書けずに、このページの中だけに残っている自分の家系図があるか（ページを離れると消えるので、app.js が確かめる） */
    onlyHere() { return !!this._held.user; },

    /** 「戻る」で復元された画面: ほかの画面で進めた作業の控えを読み直す（以前は、古い家系図がそのまま出て、次の操作で新しい控えを上書きした） */
    reread() {
        if (this.readOnly) return;
        this._kept = {}; this._own = {};
        if (this._restoreWork()) this.renderUI();
    },

    _restoreWork() {
        const mode = BirdDB.getMode(), own = this._ownWork(mode);
        let last = null;
        try { last = JSON.parse(localStorage.getItem(this.WORK_KEY) || '{}')[mode]; } catch (e) { if (!own && !this._held[mode]) return false; }
        const work = this._held[mode] || own || last;
        if (!work || !work.data || !Array.isArray(work.data.offspring)) return false;
        if (this.demoMode && work.version !== BirdDB.VERSION) return false;   // デモは版が変わったら作り直す
        if (mode === 'user' && last && (work === last || work.window === last.window)) this._seen = JSON.stringify(last);   // 控えが別の窓のものなら、知らないまま（次に書くときに _keepOther が残す）
        this.data = this.opened(work.data);
        this.targetPosition = work.targetPosition || null;
        this.familyMode = work.familyMode || 'plan';
        this.currentDemoFamily = work.demoFamily || 'C';
        this._clean = work.clean || null;
        if (!this._held[mode]) this._kept[mode] = this._state();
        return true;
    },

    /**
     * v7.3.20: データが空かどうかをチェック
     */
    isDataEmpty() {
        return !this.data.sire && !this.data.dam && (!this.data.offspring || this.data.offspring.length === 0);
    },

    /**
     * v3.7: デモ用プリセット家系図をロード
     * v7.0: Family C（推論デモ用）をロード - genotype空、pedigreeあり
     */
    loadDemoPedigree() {
        this.loadDemoFamily('C');
    },

    /**
     * v7.3.22: 指定したデモ家系図を読み込む
     * @param {string} familyId - 'A', 'B', または 'C'
     */
    loadDemoFamily(familyId) {
        if (typeof BirdDB !== 'undefined' && BirdDB.getDemoPedigreeForFamilyMap) {
            const demoData = BirdDB.getDemoPedigreeForFamilyMap(familyId);
            if (demoData) {
                this.data = demoData;
                this.targetPosition = null;
                this.currentDemoFamily = familyId;
                console.log(`[FamilyMap] Demo pedigree loaded (Family ${familyId})`);
                this.renderUI();
            } else {
                showToast(T.no_birds, 'error');
            }
        }
    },

    /**
     * v7.3.22: 自動配置 - 子レイヤーの個体からpedigreeを辿って家系図を自動構築
     * ユーザーモード専用機能
     */
    async _mayReplaceAncestors() {
        const { name, savedAt, offspring, ...rest } = this.data;
        return !Object.values(rest).some(Boolean) || this._mayReplace();
    },

    async autoPopulate() {
        // 子レイヤーに1羽以上セットされているか確認
        const offspring = this.data.offspring || [];
        if (offspring.length === 0 || !offspring[0]) {
            showToast(fmT('auto_populate_no_offspring'), 'error');
            return;
        }

        // 最初の子のDBIDを取得
        const firstChild = offspring[0];
        const birdId = firstChild.dbId || firstChild.id;

        if (!birdId) {
            showToast(fmT('auto_populate_no_pedigree'), 'error');
            return;
        }

        // BirdDB.autoPopulatePedigreeを呼び出し
        if (typeof BirdDB !== 'undefined' && BirdDB.autoPopulatePedigree) {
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
                const max = (GenoData.data() || {}).maxOffspring, all = [...currentOffspring, ...(found || []).filter(b => !placed.has(b.dbId))];
                this.data.offspring = all.slice(0, Math.max(currentOffspring.length, max));
                const cut = all.length - this.data.offspring.length;
                if (!this.data.name) this.data.name = '';
                this.targetPosition = null;
                console.log(`[FamilyMap] Auto-populated pedigree from bird: ${birdId}`);
                this.renderUI();
                if (typeof showToast !== 'undefined') {
                    showToast(fmT('auto_populate_success') + (cut ? '\n' + T.fmap_children_cut.replace('{n}', cut).replace('{max}', max) : ''), cut ? 'info' : 'success');
                }
            } else {
                showToast(fmT('auto_populate_no_pedigree'), 'error');
            }
        }
    },


    setFamilyMode(mode) {
        if (mode !== this.FAMILY_MODES.FACT && mode !== this.FAMILY_MODES.PLAN) {
            console.error('Invalid family mode:', mode);
            return;
        }
        this.familyMode = mode;
        this.renderUI();
    },

    toggleFamilyMode() {
        const newMode = this.familyMode === this.FAMILY_MODES.FACT ? this.FAMILY_MODES.PLAN : this.FAMILY_MODES.FACT;
        this.setFamilyMode(newMode);
    },

    /**
     * v7.3.18: readOnlyモードを解除して編集モードに戻る
     */
    exitReadOnly() {
        this.clearAllData();
        if (!this._restoreWork() && this.demoMode) this.loadDemoPedigree();
        this.renderUI();
    },

    /** 繁殖計画を見るだけの表示にする。作業中の家系図は控えにあり、exitReadOnly で戻る */
    showPlan(plan) {
        this._keepWork();
        this.data = plan;
        this.targetPosition = null;
        this.familyMode = this.FAMILY_MODES.PLAN;
        this.readOnly = true;
        this.renderUI();
    },

    canUseGeneticEstimation() {
        if (this.familyMode === this.FAMILY_MODES.FACT) return false;
        if (typeof BreedingValidator !== 'undefined') return BreedingValidator.canEstimateGenetics(this.familyMode);
        return true;
    },

    /** 父と母を組ませてよいか（サーバーの genetics.php が判定する）。つながらない・答えが読めないときは例外 */
    async validateBreeding(sire, dam) {
        if (!sire || !dam) return { allowed: true };
        return (await this.askPair({ sire, dam })).validation;
    },

    /** 父と母の組の評価。図に置いた祖先も、血縁に数える */
    askPair(at = {}, mode = this.familyMode) {
        const birds = this.placedBirds(at), pick = side => birds.find(b => b.place === side);
        return PairJudge.ask(pick('sire'), pick('dam'), mode, birds);
    },

    /**
     * 図の父母と祖先を、血縁を計算する形で。登録の個体は番号、手で入れた個体は名前（登録の、手で書いた祖先と同じ扱い）、名前が無ければ位置で見分ける。
     * 血統欄は、図に置いてある祖先と、空いている位置では登録の記録。以前は図の祖先を送らず、同じ祖父母を両側に置いても近交係数が 0% だった。
     * at は、これから置く個体（位置 → 個体）
     */
    placedBirds(at = {}) {
        const map = Object.fromEntries(GenoData.ancestors().map(k => [k, at[k] || this.data[k]]).filter(([, b]) => b));
        const named = k => (BirdDB.isUnknownName(map[k].name) ? '' : BirdDB.nameKey(map[k].name));
        const find = BirdDB.finder(), id = k => map[k].dbId || (named(k) ? find(map[k].name, /dam$/.test(k) ? 'dam' : 'sire') || map[k].name : PairJudge.PLACE + k);   // 雄の欄と雌の欄の同じ名前は、別の番号になる（PairJudge.numbering）
        const left = BirdDB.leftBirds(), record = i => BirdDB.getBird(i) || left.find(b => b.id === i);   // 登録から消した個体も、残した控えの親で数える
        return Object.keys(map).map(k => {
            const pedigree = { ...((record(id(k)) || (map[k].dbId && map[k]) || {}).pedigree || {}) };   // 登録にも控えにも無ければ、図に置いたときの写し
            GenoData.ancestors().filter(up => map[`${k}_${up}`]).sort((a, b) => a.length - b.length).forEach(up => {
                const now = id(`${k}_${up}`);
                if (pedigree[up] !== now) Object.keys(pedigree).filter(x => x.startsWith(up + '_')).forEach(x => { delete pedigree[x]; });   // 別の個体に替えた先は、登録の記録では分からない
                pedigree[up] = now;
            });
            return { place: k, id: id(k), sex: map[k].sex, observed: map[k].phenotype || {}, genotype: map[k].genotype || {}, inbreedingGen: map[k].inbreedingGen || 0, pedigree };
        });
    },

    /** 家系図の形: 名前・保存した日時・祖先の位置（GenoData.ancestors）・子。from にある値を入れ、無い位置は空 */
    emptyFamily(from = {}) {
        return { name: from.name || '', savedAt: from.savedAt || null, ...Object.fromEntries(GenoData.ancestors().map(p => [p, from[p] || null])), offspring: from.offspring || [] };
    },

    /**
     * v7.3.20: 全データをクリア（モード切替時に使用）
     */
    clearAllData() {
        this.data = this.emptyFamily();
        this.targetPosition = null;
        this.readOnly = false;
        this._clean = null;
        console.log('[FamilyMap] All data cleared');
    },

    /** モード（デモ・自分の登録）が替わる前に、いまのモードの作業を控える（BirdDB.onMode） */
    leaveMode() { this._keepWork(); },

    /** モードが替わったあとに、そのモードの作業中の家系図を開く */
    enterMode() {
        this.clearAllData();
        this.familyMode = this.FAMILY_MODES.PLAN;
        if (!this._restoreWork() && this.demoMode && BirdDB.getAllBirds().length) this.loadDemoPedigree();
        this.renderUI();
    },

    renderUI() {
        const container = document.getElementById('familyMapContainer');
        if (!container) return;
        if ((this.data.offspring || []).some(b => !b)) this.data.offspring = this.data.offspring.filter(Boolean);   // 壊れた保存データの空の子
        this._followRecords();
        // 入力画面に出す読みを、先にまとめて聞いておく
        Object.values(this.data).flat().filter(b => b && typeof b === 'object').forEach(b => BirdDB.view(this._asBird(b)));
        const isFact = this.familyMode === this.FAMILY_MODES.FACT;
        const familyModeLabel = isFact ? '📝 ' + fmT('fact_mode') : '🎯 ' + fmT('plan_mode');
        const familyModeClass = this.familyMode === this.FAMILY_MODES.FACT ? 'fact-mode' : 'plan-mode';
        const canInfer = this.canUseGeneticEstimation();
        const inferBtnDisabled = !canInfer || !this.targetPosition;
        const inferBtnClass = canInfer ? '' : 'disabled-mode';
        const inferBtnTitle = !canInfer ? fmT('fact_no_infer') : this.targetPosition ? '' : T.select_target;

        // v7.3.21: 現在のマップ名を表示
        const currentMapName = escapeHtml(this.getCurrentMapDisplayName());

        // v7.3.22: デモモードでのボタン制限
        // デモモードで使用不可: クリア、セーブ、ロード、インポート（横線処理）
        // デモモードで使用可能: エクスポート、JSONサンプルDL
        const demoDisabled = this.demoMode;
        const demoDisabledClass = demoDisabled ? 'fmap-btn-disabled' : '';
        const demoDisabledTitle = demoDisabled ? fmT('demo_disabled') : '';

        // v7.3.22: デモ家系図セレクタ（デモモード時のみ表示）
        const demoFamilySelector = this.demoMode ? `
            <div class="demo-family-selector">
                <label for="demoFamilySelect">📁 ${fmT('demo_family_select')}</label>
                <select id="demoFamilySelect" class="form-select" onchange="FamilyMap.loadDemoFamily(this.value)">
                    <option value="C" ${this.currentDemoFamily === 'C' ? 'selected' : ''}>C: ${fmT('demo_family_empty_c').replace(/ *\([ABC]\)/, '')}</option>
                    <option value="A" ${this.currentDemoFamily === 'A' ? 'selected' : ''}>A: ${fmT('demo_family_known_a').replace(/ *\([ABC]\)/, '')}</option>
                    <option value="B" ${this.currentDemoFamily === 'B' ? 'selected' : ''}>B: ${fmT('demo_family_known_b').replace(/ *\([ABC]\)/, '')}</option>
                </select>
            </div>` : '';

        // v7.3.18: readOnlyモード時は編集用UIを非表示
        // v7.3.19: Planner出力時はヘッダーバッジと編集モードボタンを非表示
        const readOnlyHeader = this.readOnly ? `
            <div class="family-map-header">
                <h2>🦜 ${T.family_map}</h2>
                <div class="current-map-badge">📋 ${fmT('plan_view')}</div>
                <button type="button" class="fmap-btn fmap-btn-main" id="fmapBackToEdit" onclick="FamilyMap.exitReadOnly()">↩ ${fmT('back_to_edit')}</button>
            </div>` : `
            <div class="family-map-header">
                <h2>🦜 ${T.family_map}</h2>
                ${demoFamilySelector}
                ${currentMapName && !this.demoMode ? `<div class="current-map-badge">📋 ${currentMapName}</div>` : ''}
                <div class="family-mode-toggle">
                    <button type="button" class="fmap-btn ${familyModeClass}" onclick="FamilyMap.toggleFamilyMode()" title="${fmT('mode_toggle')}">${familyModeLabel}</button>
                    <span class="mode-hint">${fmT(isFact ? 'fact_hint' : 'plan_hint').replace('{f}', String(100 * GenoData.health().inbreeding.high))}</span>
                </div>
            </div>
            <div class="fmap-toolbar">
                <button type="button" class="fmap-btn fmap-btn-main ${demoDisabledClass}" onclick="FamilyMap.saveSnapshot()" ${demoDisabled ? 'disabled' : ''} title="${demoDisabledTitle}">💾 ${T.save}</button>
                <button type="button" class="fmap-btn ${demoDisabledClass}" onclick="FamilyMap.showLoadModal()" ${demoDisabled ? 'disabled' : ''} title="${demoDisabledTitle}">📂 ${T.load}</button>
                ${!this.demoMode ? `<button type="button" class="fmap-btn" onclick="FamilyMap.autoPopulate()" title="${fmT('auto_populate_hint')}">🔄 ${fmT('auto_populate')}</button>` : ''}
                <details class="fmap-more">
                    <summary class="fmap-btn">⋯ ${fmT('family_more')}</summary>
                    <div class="fmap-more-items">
                        <button type="button" class="fmap-btn" onclick="FamilyMap.exportJSON()">📤 ${T.export}</button>
                        <button type="button" class="fmap-btn ${demoDisabledClass}" onclick="FamilyMap.showImportModal()" ${demoDisabled ? 'disabled' : ''} title="${demoDisabledTitle}">📥 ${T.import}</button>
                        <button type="button" class="fmap-btn" onclick="FamilyMap.downloadTemplate()">📄 ${fmT('family_sample_dl')}</button>
                        <button type="button" class="fmap-btn ${demoDisabledClass}" onclick="FamilyMap.clearAll()" ${demoDisabled ? 'disabled' : ''} title="${demoDisabledTitle || fmT('family_clear_hint')}">🗑️ ${fmT('family_clear_section')}</button>
                    </div>
                </details>
            </div>`;

        const hadFocus = container.contains(document.activeElement) && typeof focusKey === 'function' ? focusKey(document.activeElement) : null;
        container.innerHTML = `
            ${readOnlyHeader}
            <div id="fmapStale" role="status"></div>
            <div id="fmapConflicts" role="status"></div>
            <div class="fmap-chart">
                <h3 class="fmap-heading">${T.parents}</h3>
                <div class="fmap-pair">
                    ${this.renderCard('sire', T.sire, 'male', true)}
                    ${this.renderCard('dam', T.dam, 'female', true)}
                </div>
                <div id="inbreedingWarning" class="inbreeding-warning" role="status"></div>
                <h3 class="fmap-heading">🐣 ${T.offspring} (${(this.data.offspring || []).length})</h3>
                <div class="fmap-children" id="offspringGrid">
                    ${this.renderOffspringSlots()}
                    ${this.readOnly ? '' : `<button type="button" class="btn-add-child" onclick="FamilyMap.addOffspring()">＋ ${fmT('family_add_child')}</button>
                    <button type="button" class="btn-add-child" id="addChildFromDb" onclick="FamilyMap.addOffspringFromDB()">📂 ${fmT('family_add_child')} (${T.from_db})</button>`}
                </div>
                <h3 class="fmap-heading">${fmT('family_ancestors')}</h3>
                <div class="fmap-ancestors">
                    ${this.renderAncestors('sire', T.paternal_line)}
                    ${this.renderAncestors('dam', T.maternal_line)}
                </div>
            </div>
            <div class="inference-panel">
                <div class="target-info"><span class="target-label">${T.target}:</span><strong id="targetDisplay" class="target-name">${canInfer ? T.select_target : T.not_selected}</strong></div>
                <button class="btn btn-primary btn-infer ${inferBtnClass}" onclick="FamilyMap.runInference()" id="inferBtn" ${inferBtnDisabled ? 'disabled' : ''} title="${inferBtnTitle}">🔬 ${T.run_inference}</button>
                ${!canInfer ? `<div class="infer-mode-notice">※${fmT('fact_no_infer')}</div>` : ''}
            </div>
            <div id="inferenceResult" class="inference-result" aria-live="polite"></div>
        `;
        // 描き直しても、選んである推定対象の名前を出す（以前は「未選択」に戻り、選び直したように見えた）。個体の名前は文字として入れる
        if (this.targetPosition) document.getElementById('targetDisplay').textContent = this.getPositionLabelDetailed(this.targetPosition);
        if (!this.readOnly) this.checkParentInbreeding();
        this._keepWork();
        this.showStale();
        this.showConflicts();
        if (hadFocus) restoreFocus(document.querySelector(hadFocus) || document.getElementById('addChildFromDb'));
    },

    /** 登録から入れたあとに、登録の方が直された個体の位置。家系図で直した値もあるので、黙って替えずに知らせる */
    _staleSlots() {
        if (this.readOnly) return [];
        const slots = [...Object.keys(this.data).filter(k => this.data[k]?.dbId), ...(this.data.offspring || []).map((b, i) => (b?.dbId ? `offspring_${i}` : null)).filter(Boolean)];
        return slots.filter(p => { const b = this._birdAt(p), now = BirdDB.getBird(b.dbId); return now && b.dbUpdated !== undefined && (now.updatedAt || '') !== b.dbUpdated; });
    },
    /** 登録から入れたあとに、登録から消された個体の名前。計画の表示では、消えたか変わった個体 */
    _goneNames() {
        const birds = Object.values(this.data).flat().filter(b => b && typeof b === 'object');
        if (!this.readOnly) return birds.filter(b => b.dbId && !BirdDB.getBird(b.dbId)).map(b => b.name || this._codeOf(b));
        return birds.filter(b => b.isExisting && (!BirdDB.getBird(b.id) || (BirdDB.getBird(b.id).updatedAt || '') !== (b.dbUpdated || ''))).map(b => b.name || '—');
    },
    showStale() {
        const el = document.getElementById('fmapStale'), stale = el ? this._staleSlots() : [];
        const moved = el ? this._movedParents() : [], names = moved.map(p => this._birdAt(p).name || this.getPositionLabel(p)).join(', ');
        const gone = el ? [...new Set(this._goneNames())] : [];
        if (el) el.innerHTML = (gone.length ? `<div class="warning-box" id="fmapGone">⚠️ ${escapeHtml((this.readOnly ? T.fam_plan_stale : T.fam_gone).replace('{names}', () => gone.join(', ')))}</div>` : '') + (moved.length ? `<div class="warning-box" id="fmapMoved">⚠️ ${escapeHtml(T.fam_parents_moved.replace('{names}', () => names))}</div>` : '') + (stale.length ? `<div class="warning-box fmap-stale"><span>⚠️ ${escapeHtml(T.fam_stale.replace('{n}', stale.length))}</span><button type="button" class="btn btn-small btn-outline" id="fmapUpdate" onclick="FamilyMap.updateFromDB()">🔄 ${escapeHtml(T.fam_stale_update)}</button></div>` : '');
    },
    /** 登録から入れた個体のうち、登録では、いまの父・母の欄とは別の個体が親になっているもの */
    _movedParents() {
        if (this.demoMode || this.readOnly) return [];
        const at = p => this._birdAt(p)?.dbId, slots = [...Object.keys(this.data), ...(this.data.offspring || []).map((b, i) => `offspring_${i}`)];
        return slots.filter(p => {
            const record = at(p) && BirdDB.getBird(at(p)), above = p.startsWith('offspring_') ? '' : p + '_';
            return record && ['sire', 'dam'].some(side => at(above + side) && (record.pedigree?.[side] || at(above + side)) !== at(above + side));
        });
    },
    async updateFromDB() {
        // 家系図の中だけで直した個体は、直した内容が消えることを先に聞く
        const edited = this._staleSlots().map(p => this._birdAt(p)).filter(b => b.editedHere).map(b => b.name).join(', ');
        if (edited && !await customConfirm(T.fam_update_edited.replace('{names}', () => edited))) return;
        this._staleSlots().forEach(p => {
            const bird = this._fromRecord(BirdDB.getBird(this._birdAt(p).dbId));
            if (p.startsWith('offspring_')) this.data.offspring[parseInt(p.split('_')[1])] = bird; else this.data[p] = bird;
        });
        this.renderUI();
    },

    /** 祖先の欄を開いているか { sire, dam }。利用者が開け閉めするまでは、広い画面で開き、狭い画面でたたむ */
    _ancestorsOpen: {},

    /** 父方・母方の祖先6羽（祖父母・曾祖父母）。たたんでも、何羽入っているかを見出しに出す */
    renderAncestors(side, title) {
        const at = k => `${side}_${k}`;
        const grand = ['sire', 'dam'].map(at), great = ['sire_sire', 'sire_dam', 'dam_sire', 'dam_dam'].map(at);
        const filled = [...grand, ...great].filter(k => this.data[k]).length;
        const open = this._ancestorsOpen[side] ?? (window.innerWidth > 768 || (this.targetPosition || '').startsWith(side + '_'));
        const labels = [T.gf_father, T.gf_mother, T.gm_father, T.gm_mother];
        const sexOf = k => (k.endsWith('_sire') ? 'male' : 'female');
        return `<details class="fmap-ancestor-side" data-side="${side}" ${open ? 'open' : ''}>
            <summary onclick="FamilyMap._ancestorsOpen.${side} = !this.parentElement.open">${title}<small>${fmT('family_filled')} ${filled} / 6</small></summary>
            <h4 class="fmap-generation">${T.grandparents}</h4>
            <div class="fmap-pair">${grand.map((k, i) => this.renderCard(k, [T.grandfather, T.grandmother][i], sexOf(k))).join('')}</div>
            <h4 class="fmap-generation">${T.great_grandparents}</h4>
            <div class="fmap-pair fmap-great">${great.map((k, i) => this.renderCard(k, labels[i], sexOf(k))).join('')}</div>
        </details>`;
    },

    async checkParentInbreeding() {
        const sire = this.data.sire, dam = this.data.dam;
        if (!sire || !dam) return;
        const asked = this._pairAsked = (this._pairAsked || 0) + 1, mode = this.familyMode;
        let pair = null, failure = null;
        try { pair = await this.askPair({}, mode); } catch (e) { failure = e; }
        // 待つ間に父母かモードが替わったら、前の組の答えは出さない（描き直しのたびに聞き直している）
        if (asked !== this._pairAsked || this.data.sire !== sire || this.data.dam !== dam || this.familyMode !== mode || this.readOnly) return;
        if (!pair) { this.displayBreedingWarning({ warning: '⚠️ ' + escapeHtml(askFailure(failure)) }); return; }
        const { validation, health: h, f } = pair, items = [...h.blocks, ...h.warnings, ...h.risks];
        this.displayBreedingWarning(!validation.allowed ? validation : items.length ? {} : { warning: validation.warning });
        // 健康評価の画面と同じ判定を、同じ言葉で並べる（近交係数・系統の続けがけ・ダーク2因子など）
        const el = document.getElementById('inbreedingWarning');
        if (!el) return;
        // 近交係数が「血縁の記録が無い」「不明な親は別の個体」と仮定した値なら、健康評価の画面と同じ断りを出す
        const unsure = [...PairJudge.kinshipNotes(pair, sire, dam).map(n => n.text), PairJudge.unsureText(pair)].filter(Boolean);
        if (unsure.length) {
            el.innerHTML += `<div class="fmap-unsure" id="fmapUnsure">${unsure.map(x => `<div>ℹ️ ${escapeHtml(x)}</div>`).join('')}</div>`;
            el.style.display = 'block';
        }
        if (!items.length) return;
        el.innerHTML += `<div class="breeding-warning" id="fmapHealth"><strong>${h.riskStyle.icon} ${escapeHtml(h.riskStyle.label)}</strong> <small>F = ${(f * 100).toFixed(2)}%</small><ul style="margin:.35rem 0 0;padding-left:1.25rem;">${items.map(x => `<li>${escapeHtml(x.message)}</li>`).join('')}</ul></div>`;
        el.style.display = 'block';
    },

    displayBreedingWarning(validation) {
        const warningEl = document.getElementById('inbreedingWarning');
        if (!warningEl) return;
        if (validation.reason) {
            const typeLabel = validation.type === 'absolute' ? '🚫 ' + fmT('block_absolute') : validation.type === 'ethics' ? '⚠️ ' + fmT('block_ethics') : '❌ ' + T.error;
            warningEl.innerHTML = `<div class="breeding-block ${validation.type}"><div class="block-header">${typeLabel}</div><div class="block-message">${escapeHtml(validation.reason)}</div>${this.familyMode === this.FAMILY_MODES.FACT && validation.type !== 'absolute' ? `<div class="block-hint">※${fmT('fact_recordable')}</div>` : ''}</div>`;
            warningEl.style.display = 'block';
        } else if (validation.warning) {
            warningEl.innerHTML = `<div class="breeding-warning"><div class="warning-message">${validation.warning}</div></div>`;
            warningEl.style.display = 'block';
        } else {
            warningEl.innerHTML = '';
            warningEl.style.display = 'none';
        }
    },

    /** 画面に出す番号: 登録画面と同じ識別コード（登録から消えていれば、控えに残ったコード） */
    _codeOf(bird) { return (BirdDB.getBird(bird.dbId) || BirdDB.keptRef(bird.dbId))?.code || '—'; },

    /** 家系図の個体を、登録の個体と同じ形（羽色は observed）で読む */
    _asBird: bird => ({ sex: bird.sex, genotype: bird.genotype || {}, observed: bird.phenotype || {}, phenotype: typeof bird.colourName === 'string' ? bird.colourName : '' }),
    _colourOf(bird) { return BirdDB.phenotypeLabel(this._asBird(bird)) || '?'; },

    renderCard(position, label, defaultSex, isParent = false) {
        const bird = this.data[position];
        const isTarget = this.targetPosition === position;
        const isEmpty = !bird, where = escapeHtml(this.getPositionLabel(position));   // 読み上げでどの欄か分かるように、ボタンの名前に位置を入れる
        const emptyText = this.readOnly ? T.unknown : T.click_to_input;   // 見るだけの家系図では、押しても入力できない
        let spoken = emptyText;
        const sexSymbol = defaultSex === 'male' ? '♂' : '♀';
        let content = '';
        if (isEmpty) {
            content = `<div class="card-empty"><span class="sex-icon">${sexSymbol}</span><span class="empty-text">${emptyText}</span></div>`;
        } else {
            const colorLabel = this._colourOf(bird);
            const idDisplay = bird.dbId ? `<span class="bird-id">#${escapeHtml(this._codeOf(bird))}</span>` : '';
            spoken = [colorLabel, bird.name, bird.dbId ? '#' + this._codeOf(bird) : ''].filter(Boolean).join(' ');
            content = `<div class="card-filled"><span class="sex-icon">${bird.sex === 'male' ? '♂' : '♀'}</span><span class="pheno-color">${escapeHtml(colorLabel)}</span>${bird.name ? `<span class="bird-name">${escapeHtml(bird.name)}</span>` : ''}${idDisplay}</div>`;
        }
        const canSetTarget = this.canUseGeneticEstimation();
        const targetBtnDisabled = !canSetTarget ? 'disabled' : '';
        const targetBtnClass = !canSetTarget ? 'target-btn-disabled' : '';
        // v7.3.18: readOnlyモード時は編集ボタンを非表示
        const actionsHtml = this.readOnly ? '' : `<div class="card-actions"><button class="act-btn" onclick="event.stopPropagation(); FamilyMap.loadFromDB('${position}')" title="${T.from_db}" aria-label="${where}: ${T.from_db}">📂</button>${!isEmpty ? `<button class="act-btn del" onclick="event.stopPropagation(); FamilyMap.clearSlot('${position}')" title="${T.clear}" aria-label="${where}: ${T.clear}">×</button>` : ''}</div>`;
        // v7.3.19: readOnlyモードでも父/母には対象設定ボタンを表示（祖父母には不要）
        const isParentPosition = position === 'sire' || position === 'dam';
        const showTargetBtn = !this.readOnly || isParentPosition;
        const targetBtnHtml = showTargetBtn ? `<button aria-pressed="${isTarget}" aria-label="${where}: ${T.set_as_target}" class="target-select-btn ${isTarget ? 'active' : ''} ${targetBtnClass}" onclick="event.stopPropagation(); FamilyMap.setAsTarget('${position}')" ${targetBtnDisabled}>🎯 ${isTarget ? T.is_inference_target : T.set_as_target}</button>` : '';
        const cardClickHandler = this.readOnly ? '' : `onclick="FamilyMap.selectSlot('${position}')"`;
        return `<div class="bird-card ${isEmpty ? 'empty' : 'filled'} ${isTarget ? 'target' : ''} ${isParent ? 'parent' : ''} ${this.readOnly ? 'readonly' : ''}" data-position="${position}">
            <div class="card-header" ${cardClickHandler}><span class="card-label">${label}${sexSymbol}</span>${actionsHtml}</div>
            <div class="card-body" ${cardClickHandler}${this.readOnly ? '' : ` role="button" tabindex="0" aria-label="${where}: ${escapeHtml(spoken)}"`}>${content}</div>
            ${targetBtnHtml}
        </div>`;
    },

    renderOffspringSlots() {
        let html = '';
        const offspring = this.data.offspring || [];
        const canSetTarget = this.canUseGeneticEstimation();
        const targetBtnDisabled = !canSetTarget ? 'disabled' : '';
        const targetBtnClass = !canSetTarget ? 'target-btn-disabled' : '';
        offspring.forEach((bird, idx) => {
            const isTarget = this.targetPosition === `offspring_${idx}`;
            const colorLabel = this._colourOf(bird);
            const idDisplay = bird.dbId ? `<span class="bird-id">#${escapeHtml(this._codeOf(bird))}</span>` : '';
            // v7.3.18: readOnlyモード時は編集ボタンを非表示
            const delBtnHtml = this.readOnly ? '' : `<button class="act-btn del" onclick="event.stopPropagation(); FamilyMap.removeOffspring(${idx})" title="${T.clear}" aria-label="${T.child}${idx + 1}: ${T.clear}">×</button>`;
            // v7.3.19: readOnlyモードでも子には対象設定ボタンを表示
            const targetBtnHtml = `<button aria-pressed="${isTarget}" class="child-target-btn ${isTarget ? 'active' : ''} ${targetBtnClass}" onclick="event.stopPropagation(); FamilyMap.setAsTarget('offspring_${idx}')" ${targetBtnDisabled} aria-label="${T.child}${idx + 1}: ${T.set_as_target}">🎯${isTarget ? T.target : ''}</button>`;
            const clickHandler = this.readOnly ? '' : `onclick="FamilyMap.selectSlot('offspring_${idx}')"`;
            html += `<div class="child-card ${isTarget ? 'target' : ''} ${this.readOnly ? 'readonly' : ''}" data-position="offspring_${idx}">
                <div class="child-header" ${clickHandler}><span>${T.child}${idx + 1}</span>${delBtnHtml}</div>
                <div class="child-body" ${clickHandler}${this.readOnly ? '' : ` role="button" tabindex="0" aria-label="${T.child}${idx + 1}: ${escapeHtml([colorLabel, bird.name, bird.dbId ? '#' + this._codeOf(bird) : ''].filter(Boolean).join(' '))}"`}><span class="sex-icon">${bird.sex === 'male' ? '♂' : bird.sex === 'female' ? '♀' : '?'}</span><span class="pheno-color">${escapeHtml(colorLabel)}</span>${bird.name ? `<span class="bird-name">${escapeHtml(bird.name)}</span>` : ''}${idDisplay}</div>
                ${targetBtnHtml}
            </div>`;
        });
        return html;
    },

    setAsTarget(position) {
        if (!this.canUseGeneticEstimation()) {
            showToast(fmT('fact_no_infer'), 'error');
            return;
        }

        const previousTarget = this.targetPosition;
        this.targetPosition = position;

        // v7.3.11: renderUI()を呼ばず、部分更新のみでスクロール位置を保持
        // 前のターゲットからtarget/activeクラスを除去
        if (previousTarget) {
            const prevCard = document.querySelector(`[data-position="${previousTarget}"]`);
            if (prevCard) {
                prevCard.classList.remove('target');
                const prevBtn = prevCard.querySelector('.target-select-btn, .child-target-btn');
                if (prevBtn) {
                    prevBtn.classList.remove('active');
                    prevBtn.setAttribute('aria-pressed', 'false');
                    prevBtn.textContent = prevBtn.classList.contains('child-target-btn') ? '🎯' : '🎯 ' + T.set_as_target;
                }
            }
        }

        // 新しいターゲットにtarget/activeクラスを追加
        const newCard = document.querySelector(`[data-position="${position}"]`);
        if (newCard) {
            newCard.classList.add('target');
            const newBtn = newCard.querySelector('.target-select-btn, .child-target-btn');
            if (newBtn) {
                newBtn.classList.add('active');
                newBtn.setAttribute('aria-pressed', 'true');
                // v7.3.14: 6言語対応 - T オブジェクトから翻訳を取得
                if (newBtn.classList.contains('child-target-btn')) {
                    newBtn.innerHTML = '🎯' + T.target;
                } else {
                    newBtn.innerHTML = '🎯 ' + T.is_inference_target;
                }
            }
        }

        const inferBtn = document.getElementById('inferBtn');
        if (inferBtn) { inferBtn.disabled = !this.targetPosition || !this.canUseGeneticEstimation(); inferBtn.title = ''; }
        const targetDisplay = document.getElementById('targetDisplay');
        if (targetDisplay) targetDisplay.textContent = this.getPositionLabelDetailed(position);
        this._keepWork();
    },

    selectSlot(position) { this.openInputModal(position); },

    /** 家系図のその位置の個体 */
    _birdAt(position) {
        return (position.startsWith('offspring_') ? (this.data.offspring || [])[parseInt(position.split('_')[1])] : this.data[position]) || null;
    },

    /** 入力欄に出ている値の控え { 欄の名前: 値 }。保存のとき、利用者が変えた欄だけを記録に反映するために使う */
    _formValues(form) {
        return Object.fromEntries([...form.elements].filter(el => el.name).map(el => [el.name, el.value]));
    },

    async openInputModal(position, isNew = false) {
        const opened = this._inputSeq = (this._inputSeq || 0) + 1;
        const bird = isNew ? null : this._birdAt(position);
        let view = bird && BirdDB.knownView(this._asBird(bird));
        if (bird && !view) {
            try { [view] = await whileAsking(BirdDB.views([this._asBird(bird)])); } catch (e) { showToast(askFailure(e), 'error'); return; }
            if (opened !== this._inputSeq || this._birdAt(position) !== bird) return;   // 待つ間に別の個体を開いた・この位置の個体が替わった（隣の子に書き込まない）
        }
        let modal = document.getElementById('birdInputModal');
        if (!modal) { modal = this.createInputModal(); document.body.appendChild(modal); }
        modal.dataset.position = position;
        const form = modal.querySelector('form');
        const sexSelect = form.elements['bird_sex'];
        const sexDisplay = document.getElementById('sexDisplayOnly');
        const isOffspring = position.startsWith('offspring_');
        // 子は保存済みの性別を出す（以前は必ずオスに戻していて、メスの子を開いて保存するだけでオスになった）
        const sex = isOffspring && bird ? bird.sex : this.getDefaultSex(position);
        // 選択肢に無い保存済みの値（よく使う色の一覧に無い羽色・性別不明・未記入の羽色）は、この個体のあいだだけ選択肢に足す
        const setSelect = (el, value, label) => {
            [...el.querySelectorAll('option[data-extra]')].forEach(o => o.remove());
            if (![...el.options].some(o => o.value === value)) {
                const o = document.createElement('option');
                o.value = value; o.textContent = label; o.dataset.extra = '1';
                el.appendChild(o);
            }
            el.value = value;
        };
        const unknownLabel = `-- ${T.unknown} --`;
        setSelect(sexSelect, ['male', 'female'].includes(sex) ? sex : 'unknown', unknownLabel);
        if (isOffspring) { sexSelect.style.display = 'block'; sexDisplay.style.display = 'none'; }
        else { sexSelect.style.display = 'none'; sexDisplay.style.display = 'block'; sexDisplay.textContent = `${sex === 'male' ? `♂ ${T.male}` : `♀ ${T.female}`} (${fmT('fixed')})`; }
        this.updateModalGenotypeOptions();
        const pheno = bird ? (bird.phenotype || {}) : { baseColor: 'green' };
        form.elements['bird_name'].value = (bird && bird.name) || '';
        setSelect(form.elements['bird_baseColor'], pheno.baseColor || '', pheno.baseColor ? this.getColorLabel(pheno.baseColor) : unknownLabel);
        // 登録の「なし」は、ダーク因子を申告していない印（羽色から読む）。家系図で入れた「なし」はそのまま出す
        const darkness = !pheno.darkness || (pheno.darkness === 'none' && bird?.fromDB && !bird.darknessHere) ? 'unknown' : pheno.darkness;
        setSelect(form.elements['bird_darkness'], darkness, darkness);
        setSelect(form.elements['bird_eyeColor'], pheno.eyeColor || 'black', pheno.eyeColor);
        // SSOT: genetics.phpのLOCI定義に準拠
        UI_GENOTYPE_LOCI.map(c => c.source).forEach(locus => {
            const el = form.elements['geno_' + locus], v = view ? view.recorded[locus] : '';
            if (el) el.value = [...el.options].some(o => o.value === v) ? v : '';
        });
        this._shownValues = isNew ? null : this._formValues(form);
        modal.classList.add('active');
        modal.querySelector('.modal-content').scrollTop = 0;
        trackInput(modal);
        focusModal(modal);
    },

    getDefaultSex(position) {
        if (position === 'sire') return 'male';
        if (position === 'dam') return 'female';
        if (position.endsWith('_sire')) return 'male';
        if (position.endsWith('_dam')) return 'female';
        return 'male';
    },

    createInputModal() {
        const modal = document.createElement('div');
        modal.id = 'birdInputModal';
        modal.className = 'modal';
        const baseColorOptions = this.baseColorOptions;
        const groups = {};
        baseColorOptions.forEach(opt => { if (!groups[opt.group]) groups[opt.group] = []; groups[opt.group].push(opt); });
        let baseColorHTML = '<select name="bird_baseColor" class="form-select" onchange="matchColour(this)">';
        for (const [groupName, opts] of Object.entries(groups)) {
            baseColorHTML += `<optgroup label="${groupName}">`;
            opts.forEach(opt => { baseColorHTML += `<option value="${opt.value}">${opt.label}</option>`; });
            baseColorHTML += '</optgroup>';
        }
        baseColorHTML += '</select>';
        let eyeColorHTML = '<select name="bird_eyeColor" class="form-select">';
        this.eyeColorOptions.forEach(opt => { eyeColorHTML += `<option value="${opt.value}">${opt.label}</option>`; });
        eyeColorHTML += '</select>';
        let darknessHTML = '<select name="bird_darkness" class="form-select">';
        this.darknessOptions.forEach(opt => { darknessHTML += `<option value="${opt.value}">${opt.label}</option>`; });
        darknessHTML += '</select>';
        modal.innerHTML = `<div class="modal-content"><div class="modal-header"><h3>🐦 ${fmT('bird_input')}</h3><button type="button" class="modal-close" aria-label="${T.close}" onclick="FamilyMap.requestCloseInput()">×</button></div>
            <form onsubmit="FamilyMap.saveBirdInput(event)"><div class="form-grid"><div class="form-group" id="sexFieldContainer"><label>${T.sex}</label><select name="bird_sex" class="form-select" onchange="FamilyMap.updateModalGenotypeOptions()"><option value="male">♂ ${T.male}</option><option value="female">♀ ${T.female}</option></select><div id="sexDisplayOnly" style="display:none;padding:.5rem;background:var(--bg-secondary);border-radius:4px;font-size:1.1rem;"></div></div>
            <div class="form-group"><label>${T.name}</label><input type="text" name="bird_name" class="form-input"></div></div>
            <h4 class="section-title">👁️ ${T.observed_info}</h4><div class="form-grid"><div class="form-group"><label>${T.base_color_observed}</label>${baseColorHTML}</div><div class="form-group"><label>${T.eye_color}</label>${eyeColorHTML}</div><div class="form-group"><label>${T.dark_factor}</label>${darknessHTML}</div></div>
            <h4 class="section-title">🧬 ${T.genotype_info}</h4><div class="form-grid genotype-grid" id="familyGenotypeFields"></div>
            <div class="btn-group"><button type="submit" class="btn btn-primary">✓ ${T.save}</button><button type="button" class="btn btn-outline" onclick="FamilyMap.requestCloseInput()">${T.cancel}</button></div></form></div>`;
        return modal;
    },

    updateModalGenotypeOptions() {
        const modal = document.getElementById('birdInputModal');
        if (!modal) return;
        const container = modal.querySelector('#familyGenotypeFields');
        if (!container) return;
        const sex = modal.querySelector('[name="bird_sex"]')?.value;
        const unknownOption = ['', `-- ${T.unknown} --`];

        // SSOT: Use global constants from genetics.php
        if (typeof GENOTYPE_OPTIONS === 'undefined' || typeof UI_GENOTYPE_LOCI === 'undefined') {
            console.warn('[FamilyMap] GENOTYPE_OPTIONS or UI_GENOTYPE_LOCI not defined');
            return;
        }

        const loci = UI_GENOTYPE_LOCI.map(config => {
            const source = GENOTYPE_OPTIONS[config.source];
            let options;
            if (source.male && source.female) {
                // Sex-linked locus
                // 性別不明の子は、記録がどちらの形でもありうるので両方を並べる
                options = sex === 'male' ? source.male : sex === 'female' ? source.female : [...source.male, ...source.female];
            } else {
                // Autosomal locus
                options = source.options;
            }
            return {
                key: config.source,   // 欄の名前は座位名にそろえる（保存・読み込みが geno_<座位名> で引く）
                label: (LOCI_MASTER[config.source]?.name || {})[LANG === 'ja' ? 'ja' : 'en'] || config.label,
                options: [unknownOption, ...options]
            };
        });

        // 欄を作り直しても、新しい選択肢にある値は残す（以前は性別を変えると、入力した全座位が消えた）
        const kept = Object.fromEntries([...container.querySelectorAll('select')].map(el => [el.name, el.value]));
        // 性別を替えて戻したら、消えた伴性の値も戻す
        const values = this._genoBySex = modal.classList.contains('active') ? this._genoBySex || {} : {};
        if (container.dataset.sex) values[container.dataset.sex] = kept;
        container.dataset.sex = sex;
        const lost = [];
        container.innerHTML = loci.map(locus => `<div class="form-group"><label class="form-label">${locus.label}</label><select name="geno_${locus.key}" class="form-select">${locus.options.map(([val, label]) => `<option value="${val}">${label}</option>`).join('')}</select></div>`).join('');
        [...container.querySelectorAll('select')].forEach(el => {
            const has = v => v && [...el.options].some(o => o.value === v);
            if (has(kept[el.name])) el.value = kept[el.name];
            else if (!kept[el.name] && has((values[sex] || {})[el.name])) el.value = values[sex][el.name];
            else if (kept[el.name]) lost.push(el.closest('.form-group').querySelector('label').textContent);
        });
        if (lost.length && modal.classList.contains('active')) showToast(T.sex_loci_cleared.replace('{loci}', lost.join(', ')));
        if (typeof linkLabels === 'function') linkLabels(modal);
    },

    /** × ・キャンセル・Esc: 入力の途中なら、破棄してよいか聞いてから閉じる */
    async requestCloseInput() { if (await confirmDiscard(document.getElementById('birdInputModal'))) this.closeInputModal(); },

    closeInputModal() { this._inputSeq = (this._inputSeq || 0) + 1; this._releaseInput?.(); const modal = document.getElementById('birdInputModal'); if (modal) { modal.classList.remove('active'); if (typeof releaseModal === 'function') releaseModal(modal); } },

    /**
     * 入力欄から個体の記録を作る。元の記録（prev）があれば、開いたときの値から変わった欄だけを反映し、ほかは元のまま残す
     * （ID・羽色の出どころ・ハプロタイプ・「不明」の一覧など、画面に欄の無い記録を消さない）。
     * 遺伝子型は、直した座位だけを genetics.php の BirdRecord が記録に反映する。つながらないときは例外
     */
    async _birdFromForm(form, prev, sex) {
        const shown = this._shownValues || {}, now = this._formValues(form);
        const changed = name => !prev || now[name] !== shown[name];
        const bird = prev ? { ...prev } : { tentativeGeno: {} };
        if (changed('bird_sex') || ['male', 'female'].includes(sex)) bird.sex = sex;   // 性別不明の記録を無変更で保存したら、元の値のまま
        if (changed('bird_name')) bird.name = now['bird_name'].trim();
        const phenotype = { ...((prev && prev.phenotype) || {}) };
        ['baseColor', 'darkness', 'eyeColor'].filter(k => changed('bird_' + k)).forEach(k => { phenotype[k] = now['bird_' + k]; });
        if (prev && changed('bird_darkness')) bird.darknessHere = true;   // ここで選んだ「なし」は、申告（登録から来た「なし」は、申告なし）
        if (!prev || JSON.stringify(phenotype) !== JSON.stringify(prev.phenotype || {})) bird.phenotype = phenotype;
        if (prev && phenotype.baseColor !== (prev.phenotype || {}).baseColor) delete bird.colourName;   // 前の羽色に付いていた独自の名前（登録の updateBird と同じ）

        const loci = UI_GENOTYPE_LOCI.map(c => c.source), touched = loci.filter(l => changed('geno_' + l));
        if (prev && !touched.length && bird.sex === prev.sex && !['baseColor', 'darkness', 'eyeColor'].some(k => changed('bird_' + k))) return bird;
        const answer = await askServer(JSON.stringify({ action: 'genotype', bird: { sex: (prev || bird).sex, genotype: (prev && prev.genotype) || {} },
            values: Object.fromEntries(loci.map(l => [l, now['geno_' + l]])), changed: touched, sex: bird.sex, registered: !!(prev && prev.fromDB), colour: now['bird_baseColor'],
            phenotype: { baseColor: now['bird_baseColor'], darkness: now['bird_darkness'], eyeColor: now['bird_eyeColor'] } }));
        if (!answer.success) throw new Error(answer.error);
        if (!answer.fits) return { refused: T.reg_color_conflict, field: 'bird_baseColor' };
        if (answer.conflicts.length) {
            const c = answer.conflicts[0], eye = c.code === 'eye_conflict', word = v => T[(eye ? 'eye_' : 'dark_') + v] || v;
            return { refused: T.fam_look_conflict.replace('{field}', eye ? T.eye_color : T.dark_factor).replace('{value}', word(c.value)).replace('{colour}', this.getColorLabel(c.colour)), field: eye ? 'bird_eyeColor' : 'bird_darkness' };
        }
        if (!prev && !loci.some(l => now['geno_' + l])) { bird.genotype = {}; return bird; }   // 遺伝子型を何も入れていない新しい個体
        if (!prev || touched.length || bird.sex !== prev.sex) { bird.genotype = answer.genotype; delete bird.colourName; }
        return bird;
    },

    async saveBirdInput(event) {
        event.preventDefault();
        const button = event.target.querySelector('[type="submit"]');
        if (button.disabled) return;
        button.disabled = true;
        const unlock = lockInputs(event.target), release = this._releaseInput = () => { this._releaseInput = null; button.disabled = false; unlock(); };
        let field;
        try { field = await this._saveInput(event); } finally { if (this._releaseInput === release) release(); }   // 待つ間に閉じたら、閉じた側が解いている
        if (field) { field.scrollIntoView({ block: 'center' }); field.focus({ preventScroll: true }); }   // 断った欄へ動かす（確かめる間は欄を止めているので、解いてから）
    },

    async _saveInput(event) {
        // 確かめる間に窓を閉じた（または別の個体を開いた）ら、保存しない。以前は、閉じて捨てたはずの子が、あとから家系図に加わった
        const opened = this._inputSeq, closed = () => opened !== this._inputSeq || this.readOnly;   // 繁殖計画の表示に替わっていても、計画の図へは書かない
        const modal = document.getElementById('birdInputModal');
        const position = modal.dataset.position;
        const form = event.target;
        let sex;
        if (position.startsWith('offspring_')) sex = form.elements['bird_sex'].value;
        else sex = this.getDefaultSex(position);
        let bird;
        try { bird = await this._birdFromForm(form, this._shownValues ? this._birdAt(position) : null, sex); }
        catch (e) { if (!closed()) showToast(askFailure(e), 'error'); return; }
        if (closed()) return;
        if (bird.refused) { showToast(bird.refused, 'error'); return form.elements[bird.field]; }
        // 手で書いた名前が登録の個体と同じ: 同じ鳥なら、その個体の血縁を数える（以前は黙って別の鳥として扱い、近い血縁の組を「安全」と出した）
        if (!position.startsWith('offspring_') && !bird.dbId && bird.name && !BirdDB.isUnknownName(bird.name) && BirdDB.nameKey(this._birdAt(position)?.name) !== BirdDB.nameKey(bird.name)) {
            const same = ancestorMatches(bird.name, position);
            if (same.length === 1) {
                if (await customConfirm(fmT('fam_same_bird').replace('{text}', () => bird.name).replace('{name}', () => birdTag(same[0])))) {
                    const loop = this.checkCircularReference(position, same[0].id);
                    if (loop) { showToast(loop, 'error'); return; }
                    const kept = this._fromRecord(same[0]), told = bird.phenotype?.baseColor || Object.keys(bird.genotype || {}).length;
                    bird = told ? { ...kept, ...bird, id: kept.id, dbId: kept.id, pedigree: kept.pedigree, editedHere: true } : kept;   // 名前だけを書いたのなら、登録の記録のまま置く
                }
            } else if (same.length && !await customConfirm(fmT('ancestor_many').replace('{role}', this.getPositionLabel(position)).replace('{text}', () => bird.name).replace('{names}', () => namesOf(same)))) return;
            if (closed()) return;
        }
        // 羽色・遺伝子型・性別に触っていなければ（名前だけ直した）、前からある食い違いでは断らない（図の上に出してある）
        const old = this._birdAt(position), traits = b => JSON.stringify([b.sex, b.genotype || {}, b.phenotype?.baseColor, b.phenotype?.eyeColor, (b.phenotype?.darkness || 'none').replace('unknown', 'none')]);
        const found = old && traits(old) === traits(bird) ? null : await this.checkGeneticConsistency(position, bird);
        if (closed()) return;
        // 不完全浸透で説明のつく食い違いは、実際の記録としてはありうる: 確かめてから入れる
        if (found && !(found.possible && this.familyMode === this.FAMILY_MODES.FACT)) { showToast(found.text, 'error'); return; }
        if (found && (!await customConfirm(`${found.text}\n\n${fmT('fact_continue')}`) || closed())) return;
        if (position === 'sire' || position === 'dam') {
            const otherParent = position === 'sire' ? this.data.dam : this.data.sire;
            if (otherParent) {
                const sire = position === 'sire' ? bird : otherParent;
                const dam = position === 'dam' ? bird : otherParent;
                let validation;
                // つながらなければ、確かめられないので入れない
                try { validation = await this.validateBreeding(sire, dam); } catch (e) { if (!closed()) showToast(askFailure(e), 'error'); return; }
                if (closed()) return;
                if (!validation.allowed) {
                    if (validation.type === 'absolute') { showToast(validation.reason, 'error'); return; }
                    if (validation.type === 'ethics' && this.familyMode === this.FAMILY_MODES.PLAN) { showToast(validation.reason, 'error'); return; }
                    if (this.familyMode === this.FAMILY_MODES.FACT) {
                        const proceed = await customConfirm(`${validation.reason}\n\n${fmT('fact_recordable')}\n${fmT('fact_continue')}`);
                        if (!proceed || closed()) return;
                    }
                }
            }
        }
        await confirmAnswered();
        if (closed()) return;
        // 登録から入れた個体を家系図で直した: 登録は変わらないことを伝える
        const before = this._birdAt(position);
        if (before && bird.dbId && JSON.stringify(before) !== JSON.stringify(bird)) { bird.editedHere = true; showToast(T.fam_edited_here, 'info'); }
        if (position.startsWith('offspring_')) { const idx = parseInt(position.split('_')[1]); if (!this.data.offspring) this.data.offspring = []; this.data.offspring[idx] = bird; }
        else this.data[position] = bird;
        this.closeInputModal();
        document.querySelectorAll('#toasts .toast-error').forEach(el => el.remove());   // 直して保存できた: 前の「直してください」を残さない
        this.renderUI();
    },

    /** 子を足せるか。上限は正本（genetics.php の AgapornisLoci::MAX_OFFSPRING。GENOTYPE_DATA.maxOffspring）。家族推定も同じ上限で受け付ける */
    _canAddOffspring() {
        if (!this.data.offspring) this.data.offspring = [];
        const maxOffspring = (GenoData.data() || {}).maxOffspring;
        if (this.data.offspring.length < maxOffspring) return true;
        showToast(fmT('max_children').replace('{n}', maxOffspring), 'error');
        return false;
    },

    addOffspring() {
        if (!this._canAddOffspring()) return;
        // 子は保存したときに加える（以前は先に空の子を足していて、キャンセルすると羽色不明のオスが残り、推定にも送られた）
        this.openInputModal(`offspring_${this.data.offspring.length}`, true);
    },

    /** 登録済みの個体を子として足す（「自動配置」は、この子の血統から家系図を作る） */
    addOffspringFromDB() {
        if (this._canAddOffspring()) return this.loadFromDB(`offspring_${this.data.offspring.length}`);
    },

    async removeOffspring(idx) {
        if (await customConfirm(this._removeMessage(`offspring_${idx}`))) {
            this.data.offspring.splice(idx, 1);
            // 後ろの子は番号が1つ詰まるので、推定対象の番号も詰める（以前は、対象が次の個体に替わっていた）
            const t = /^offspring_(\d+)$/.exec(this.targetPosition || '');
            if (t && Number(t[1]) === idx) this.targetPosition = null;
            else if (t && Number(t[1]) > idx) this.targetPosition = `offspring_${Number(t[1]) - 1}`;
            this.renderUI();
        }
    },

    _removeMessage(position) {
        const bird = this._birdAt(position), label = this.getPositionLabel(position);
        return fmT('delete_one').replace('{name}', () => (bird && bird.name ? `${label} (${bird.name})` : label));
    },

    async clearSlot(position) {
        if (position.startsWith('offspring_')) return this.removeOffspring(parseInt(position.split('_')[1]));
        if (!await customConfirm(this._removeMessage(position))) return;
        this.data[position] = null;
        if (this.targetPosition === position) this.targetPosition = null;
        this.renderUI();
        document.querySelector(`[data-position="${position}"] .card-body`)?.focus({ preventScroll: true });   // 外した欄に留まる
    },

    /** 登録済みの個体から選んで入れる。自分の祖先や子孫の位置にすでに入っている個体は入れない */
    async loadFromDB(position) {
        const expectedSex = position.startsWith('offspring_') ? null : this.getDefaultSex(position);
        const birds = BirdDB.getAllBirds();
        const filtered = expectedSex ? birds.filter(b => b.sex === expectedSex) : birds;
        if (!filtered.length) { showToast(birds.length ? T.no_match : T.no_birds, 'error'); return; }
        const sexMark = expectedSex === 'male' ? ' ♂' : expectedSex === 'female' ? ' ♀' : '';
        const idx = await customSelect(`${this.getPositionLabel(position)}: ${fmT('pick_bird')}${sexMark}`,
            filtered.map(b => ({ label: `${birdTag(b)} - ${getPhenotypeDisplay(b)}${statusTag(b)}` })));
        if (idx === null) return;
        const selected = filtered[idx], conflict = this.checkCircularReference(position, selected.id);
        if (conflict) { showToast(conflict, 'error'); return; }
        const now = this._birdAt(position);
        if (now?.editedHere && !await customConfirm(T.fam_update_edited.replace('{names}', () => now.name || this.getPositionLabel(position)))) return;
        const birdData = this._fromRecord(selected);
        if (position.startsWith('offspring_')) this.data.offspring[parseInt(position.split('_')[1])] = birdData;
        else this.data[position] = birdData;
        this.renderUI();
    },

    /** 登録の記録から、家系図に置く個体を作る */
    _fromRecord(record) { return BirdDB.mapBird(record); },

    /**
     * 家系図に置いた登録済みの個体は、登録の記録が正本。いまの記録の中身にそろえる。
     * 家系図の中だけで直した個体（editedHere）は利用者がここで書いた値なので替えず、登録が変わったら知らせる（showStale）。
     * 登録から消えた個体は、最後の中身のまま残る
     */
    _follow(b, p) {
        const record = this._recordFor(b, p);
        if (!record) return b;
        const content = x => JSON.stringify([x.name || '', x.sex, x.inbreedingGen || 0, ...[x.phenotype, x.genotype].map(v => Object.entries(v || {}).sort())]), now = this._fromRecord(record);
        if (content(now) === content(b)) { b.dbUpdated = now.dbUpdated; b.pedigree = now.pedigree; return b; }
        // 記録が変わっていないのに中身が違う: 手で直したファイルでの、家系図の中だけの変更
        return b.dbUpdated === undefined || b.dbUpdated === now.dbUpdated ? { ...b, dbUpdated: b.dbUpdated || '', editedHere: true } : now;
    },
    /** 置いてある全部の個体を、いまの記録にそろえる。登録の変更で中身が替わったら true */
    _followRecords() {
        if (this.readOnly) return false;   // 繁殖計画の表示は、立てたときの個体を出す
        let moved = false;
        BirdDB.withSnapshot(() => { Object.assign(this.data, this._eachSlot(this.data, (b, p) => { const now = this._follow(b, p); moved = moved || (now !== b && !now.editedHere); return now; })); });
        return moved;
    },

    /** 登録が変わった（BirdDB.onChange）: 置いてある個体が変わったときだけ描き直す（推論の結果は前の記録のものなので消える） */
    recordsChanged() { if (this._followRecords()) this.renderUI(); else this.showStale(); },

    async clearAll() {
        const count = Object.values(this.data).flat().filter(b => b && typeof b === 'object').length;
        if (await customConfirm(T.confirm_clear.replace('{n}', count) + (this._isUnsaved() ? '\n' + T.clear_unsaved : ''))) {
            this.data = this.emptyFamily();
            this.targetPosition = null;
            this.renderUI();
        }
    },

    getPositionLabel(position) {
        if (position.startsWith('offspring_')) return `${T.child}${parseInt(position.split('_')[1]) + 1}`;
        return BirdDB.positionName(position);
    },

    getPositionLabelDetailed(position) {
        const bird = position.startsWith('offspring_') ? this.data.offspring[parseInt(position.split('_')[1])] : this.data[position];
        const posLabel = this.getPositionLabel(position);
        if (!bird) return posLabel;
        let detail = posLabel;
        if (bird.name) detail += ` (${bird.name})`;
        if (bird.dbId) detail += ` #${this._codeOf(bird)}`;
        return detail;
    },

    async runInference(scroll = true) {
        if (!this.canUseGeneticEstimation()) { showToast(fmT('fact_no_infer'), 'error'); return; }
        if (!this.targetPosition) { showToast(T.select_target, 'error'); return; }
        const inferData = { target: this.targetPosition, birds: this.collectBirdsForInference() };
        if (inferData.birds.length < 2) { showToast(fmT('need_two'), 'error'); return; }
        const asked = JSON.stringify(inferData), turn = this._inferSeq = (this._inferSeq || 0) + 1;
        document.getElementById('inferenceResult').innerHTML = `<div class="loading">🔬 ${T.inferring}...</div>`;
        const show = html => { document.getElementById('inferenceResult').innerHTML = html; };
        let result = null, failure = null;
        try {
            result = await askServer(asked);
            if (result.error === 'calc_too_long') { failure = new Error(result.error); result = null; throw failure; }
            if (!result.success) console.error('Inference error:', result.error);
        } catch (e) { failure = e; console.error('Inference failed:', e); }
        if (turn !== this._inferSeq) return;   // もう一度押された: あとの問い合わせの答えを出す
        // 待つ間に対象か家系図が変わった: 前の対象の結果を、いまの対象の名前で出さない（以前は、メスの対象にオスの結果が出た）
        if (!this.canUseGeneticEstimation() || asked !== JSON.stringify({ target: this.targetPosition, birds: this.collectBirdsForInference() })) {
            if (document.querySelector('#inferenceResult .loading')) show('');
            return;
        }
        if (result && result.success) this.displayInferenceResult(result);
        else show(`<div class="error">❌ ${escapeHtml(result ? T.inference_error : askFailure(failure))}</div>`);
        // 「推論実行」は画面の下にいつも出ているので、押した場所から結果まで動かす
        if (scroll) document.getElementById('inferenceResult').scrollIntoView({ block: 'start' });
    },

    /** 推論に送る記録。計算に使うものだけにする（名前・コードはサーバーに送らない） */
    collectBirdsForInference() {
        const birds = [], numbers = PairJudge.numbering();
        // 手で入れた祖先は、血縁の計算（placedBirds）と同じく、同じ名前なら同じ1羽
        const placed = [...this.placedBirds().filter(b => !String(b.id).startsWith(PairJudge.PLACE)), ...(this.data.offspring || []).map((b, i) => ({ place: `offspring_${i}`, id: b?.dbId })).filter(b => b.id)];
        const same = new Map(placed.map(b => [b.place, numbers.ancestor(b.id)]));
        // 同じ登録の個体が2か所に居れば、同じ番号（その場かぎりの通し番号）を付ける。サーバーは、同じ1羽として数える
        // 送る欄は、ここに並べたものだけ（手で書いたファイルの個体には、コードやメモなど、ほかの欄があることがある）
        const asInput = ({ sex, phenotype, genotype, fromDB, tentativeGeno }, position) => ({ sex, phenotype, genotype, fromDB, tentativeGeno, position, ...(same.has(position) ? { individual: same.get(position) } : {}) });
        GenoData.ancestors().forEach(pos => { if (this.data[pos]) birds.push(asInput(this.data[pos], pos)); });
        (this.data.offspring || []).forEach((bird, idx) => { if (bird) birds.push(asInput(bird, `offspring_${idx}`)); });
        // 空欄の祖先を推定する: 性別だけが分かる個体として送る
        const blank = this.targetPosition;
        if (blank && birds.length && !this._birdAt(blank)) birds.push({ position: blank, sex: /sire$/.test(blank) ? 'male' : 'female', phenotype: {}, genotype: {} });
        return birds;
    },

    /** 推論結果の表示。確率・確信度は genetics.php（FamilyEstimatorV3）の計算結果をそのまま出す */
    displayInferenceResult(result) {
        const resultEl = document.getElementById('inferenceResult');
        const conf = result.confidence || {};
        const langKey = (typeof LANG !== 'undefined' && LANG === 'ja') ? 'ja' : 'en';
        const locusName = key => ((typeof LOCI_MASTER !== 'undefined' && LOCI_MASTER[key] && LOCI_MASTER[key].name) || {})[langKey] || key;
        let html = `<div class="inference-success"><h3>🔬 ${escapeHtml(T.inference_result)}</h3><div class="target-info"><strong>${escapeHtml(T.target)}:</strong> ${escapeHtml(this.getPositionLabelDetailed(this.targetPosition))}</div>`;
        if (!this._birdAt(this.targetPosition)) html += `<p id="famBlankTarget"><small>ℹ️ ${escapeHtml(T.fam_blank_target)}</small></p>`;
        if ((conf.inconsistentLoci || []).length) {
            html += `<div class="error">⛔ ${escapeHtml(T.fam_inconsistent)}: ${conf.inconsistentLoci.map(l => escapeHtml(locusName(l))).join(', ')}</div>`;
        } else {
            html += `<div class="confidence-summary"><div>${escapeHtml(T.fam_mean_locus_conf)}: <strong>${escapeHtml(conf.meanLocus)}%</strong></div>`
                + `<div>${escapeHtml(T.fam_all_loci_conf)}: <strong>${conf.allLoci < 0.1 ? '&lt; 0.1' : (conf.allLociExact ? '' : '≈ ') + escapeHtml(conf.allLoci)}%</strong>${conf.allLociExact ? '' : ' <small>(' + escapeHtml(T.fam_all_loci_approx) + ')</small>'}</div>`
                + `<small>${escapeHtml(T.fam_conf_note)} ${escapeHtml(T.fam_assumptions)}</small></div>`;
        }
        // 組で推定した座位（ダークとバイオレット、性別が不明の個体の性別と伴性の座位）: 座位ごとの一番を並べただけでは、組の確率が分からない
        [conf.jointTop, conf.sexTop].filter(Boolean).forEach(top => {
            const loci = [...(top.sex ? [T.sex] : []), ...top.loci.map(locusName)].join(' + '), genotypes = [...(top.sex ? [top.sex === 'male' ? '♂' : '♀'] : []), ...top.genotypes].join(' ');
            html += `<div class="fam-joint-top"><small>ℹ️ ${escapeHtml(T.fam_joint_top.replace('{loci}', () => loci).replace('{genotypes}', () => genotypes).replace('{p}', top.probability))}</small></div>`;
        });
        (result.inputIssues || []).forEach(i => { html += `<div class="warning">⚠️ ${escapeHtml(T.fam_input_issue.replace('{value}', `${i.position} / ${i.locus} = ${i.value}`))}</div>`; });
        html += '<ul class="locus-results">';
        (result.loci || []).forEach(l => {
            const cands = (l.candidates || []).map(c => `${escapeHtml(c.genotype)} <span class="prob">(${escapeHtml(c.probability)}%)</span>`).join(', ');
            html += `<li><strong>${escapeHtml(locusName(l.locusKey))}:</strong> ${l.inconsistent ? '⛔ ' + escapeHtml(T.fam_inconsistent) : cands}${l.nonPenetrancePossible ? ' <small class="fam-non-penetrance">ℹ️ ' + escapeHtml(T.fam_non_penetrance) + '</small>' : ''}${l.hiddenPossible ? ' <small class="fam-pied-hidden">ℹ️ ' + escapeHtml(T.fam_pied_hidden) + '</small>' : ''}${l.priorSensitive ? ' <small title="' + escapeHtml(T.fam_prior_sensitive) + '">※</small>' : ''}</li>`;
        });
        html += '</ul>' + (typeof NOTATION_HTML === 'undefined' ? '' : NOTATION_HTML);
        // 同じ注は、座位ごとに繰り返さず、1度だけ書く
        if ((result.loci || []).some(l => l.priorSensitive)) html += `<p><small>※ ${escapeHtml(T.fam_prior_sensitive)}</small></p>`;
        // 連鎖の相（ヘテロが2座位以上の組）: 家系図の父・母と子から推定した並べ方の確率（genetics.php の phasePosterior）
        Object.entries(result.linkage || {}).forEach(([group, g]) => {
            if (!g || !Array.isArray(g.arrangements)) return;
            const label = (g.loci || []).map(locusName).join('–');
            let text;
            if (!g.consistent) text = T.phase_estimate_conflict;
            else if (!g.informative) text = g.recorded ? '' : T.unknown;
            else text = g.arrangements.slice().sort((a, b) => b.probability - a.probability)
                .map(a => `${a.label} ${a.percent}%`).join(' / ');
            if (g.noDouble) text += ` — ${T.phase_no_double}`;
            if (g.priorSensitive) text += ` ※${T.fam_prior_sensitive}`;
            // 推定は、対象に記録した相を使わない。記録した相があれば、推定と分けて並べる
            if (g.recorded) text = `${T.phase_recorded} ${g.recorded}` + (text ? ` ｜ ${g.consistent ? T.phase_estimate + ': ' : ''}${text}` : '');
            html += `<div class="fam-phase"><strong>${escapeHtml(T.phase)}${LANG === 'ja' ? `（${escapeHtml(label)}）` : ` (${escapeHtml(label)})`}:</strong> ${escapeHtml(text)}</div>`;
        });
        // 決まらない座位を決める試し交配（genetics.php の generateTestBreedingProposals）
        if ((result.testBreedings || []).length) {
            const fill = (key, x) => escapeHtml(Object.entries({ ...(x.params || {}), n: x.minOffspring ?? '', p: x.chance ?? '' }).reduce((s, [k, v]) => s.replace(`{${k}}`, () => (k === 'locus' ? locusName(v) : v)), T[key] || ''));
            html += `<details class="fam-test-breeding"><summary>🧪 ${escapeHtml(T.test_breeding_proposal)} (${result.testBreedings.length})</summary><ul>` + result.testBreedings.map(x => `<li><strong>${escapeHtml((x.loci || [x.locus]).map(locusName).join(' / '))}:</strong> ${fill(x.recommendationKey, x)}<br><small>${escapeHtml(T.determination_by_offspring)}: ${fill(x.expectedResultKey, x)}${x.minOffspring ? ` (${fill('tb_min_offspring', x)})` : ''}${x.noteKey ? `<br>⚠️ ${fill(x.noteKey, x)}` : ''}</small></li>`).join('') + '</ul></details>';
        }
        const plain = Object.entries(this.data).flatMap(([k, v]) => (k === 'offspring' ? v : [v])).filter(b => b && typeof b === 'object' && !b.phenotype?.baseColor);
        if (plain.length) html += `<p class="fam-no-colour"><small>ℹ️ ${escapeHtml(T.fam_no_colour.replace('{names}', () => plain.map(b => b.name || '—').join(', ')))}</small></p>`;
        // 推定の結果は記録に入らない: 登録済みの個体なら、記録する画面へ進める
        const target = this._birdAt(this.targetPosition);
        if (!this.demoMode && target?.dbId && BirdDB.getBird(target.dbId)) html += `<p class="fam-record">💡 ${escapeHtml(T.fam_record_result)} <button type="button" class="btn btn-small btn-outline" id="recordResult" data-bird="${escapeHtml(target.dbId)}" onclick="showTab('birddb'); editBird(this.dataset.bird)">✏️ ${escapeHtml(T.edit)}</button></p>`;
        html += '</div>';
        resultEl.innerHTML = html;
    },


    async saveSnapshot() {
        const typed = await customPrompt(fmT('save_name'), this.data.name || '');
        if (typed === null || typed === undefined) return;
        const name = typed.trim();
        if (!name) { showToast(fmT('save_name'), 'error'); return this.saveSnapshot(); }   // 空のまま OK: 黙って閉じず、もう一度聞く
        // 書く直前の一覧に対して書く。聞いている間に別の窓で足された・替えられた家系図を、古い一覧で消さない
        let maps, same;
        for (let agreed = null; ; agreed = maps[same].savedAt || '') {
            maps = BirdDB.savedFamilyMaps(); same = maps.findIndex(m => m && m.name === name);
            if (same < 0 || (maps[same].savedAt || '') === agreed) break;
            if (!await customConfirm(fmT('overwrite').replace('{name}', () => name))) return;
        }
        const snapshot = { ...this.packed(this.data), name, savedAt: new Date().toISOString(), targetPosition: this.targetPosition, familyMode: this.familyMode };
        if (same >= 0) maps[same] = snapshot; else maps.push(snapshot);
        if (!BirdDB.storeFamilyMaps(maps)) { showToast(T.storage_full, 'error'); return; }
        this.data.name = name;
        this.data.savedAt = snapshot.savedAt;
        this._clean = this._core();
        // 名前の表示を直す。推論の結果は残す
        const shown = document.getElementById('inferenceResult'), result = shown ? shown.innerHTML : '';
        this.renderUI();
        document.getElementById('inferenceResult').innerHTML = result;
        showToast(fmT('saved'), 'success');
    },

    async showLoadModal() {
        const maps = BirdDB.savedFamilyMaps();
        if (!maps.length) { showToast(fmT('no_maps'), 'error'); return; }
        const pick = await customSelect(fmT('pick_map'), maps.map(m => ({ label: `${m.name || fmT('untitled')}${m.savedAt ? ' - ' + PedigreeGenerator.localTime(new Date(m.savedAt)) : ''}` })), true);
        if (pick && pick.remove !== undefined) {
            // 保存した家系図を消す（ブラウザの保存容量を空ける、ただ1つの手段）
            const gone = maps[pick.remove];
            if (await customConfirm(`${gone.name || fmT('untitled')}\n${T.confirm_delete}`)) {
                // 選んだ1枚だけを、いまの一覧から外す（聞いている間に別の窓で足された家系図は残す）
                const now = BirdDB.savedFamilyMaps(), at = now.findIndex(m => m && m.name === gone.name && m.savedAt === gone.savedAt);
                if (at >= 0) now.splice(at, 1);
                if (at >= 0 && !BirdDB.storeFamilyMaps(now)) { showToast(T.storage_full, 'error'); return; }
                showToast(T.deleted, 'success');
                // いま開いている家系図の控えを消した: 残っているのは画面の分だけなので、置き換える前に聞く
                if (gone.name === this.data.name && !now.some(m => m && m.name === gone.name)) { this._clean = null; this._keepWork(); }
            }
            if (BirdDB.savedFamilyMaps().length) await this.showLoadModal();
            return;
        }
        if (pick !== null && await this._mayReplace()) this.loadSnapshot(maps[pick]);
    },

    /** 名前で選んだ家系図そのものを開く（一覧の番号で引き直すと、別の窓で消されたときに隣の図が開く） */
    loadSnapshot(snapshot) {
        if (!snapshot) return;
        if (!this.isReadable(snapshot)) { showToast(T.import_invalid, 'error'); return; }
        this.data = this.emptyFamily(this.opened(snapshot));
        this.targetPosition = snapshot.targetPosition || null;
        this.familyMode = snapshot.familyMode || 'plan';
        this._followRecords();
        this._clean = this._core();
        this.renderUI();
    },

    exportJSON() {
        const json = JSON.stringify({ ...this.data, familyMode: this.familyMode }, null, 2);
        const blob = new Blob([json], { type: 'application/json' });
        saveFile(blob, `family_map_${[fileWord(this.getCurrentMapDisplayName()), fileStamp()].filter(Boolean).join('_')}.json`);
    },

    /**
     * v7.3.21: 現在のマップ表示名を取得
     * @returns {string} 表示名（名前がない場合は空文字）
     */
    getCurrentMapDisplayName() {
        if (this.data.name) return this.data.name;
        return this.isDataEmpty() ? '' : fmT('unsaved_map');
    },

    /**
     * v7.3.21: JSONインポートモーダルを表示
     */
    showImportModal() {
        document.getElementById('familyImportModal')?.remove();
        const modal = document.createElement('div');
        modal.id = 'familyImportModal';
        modal.className = 'modal active';
        modal.innerHTML = `<div class="modal-content"><div class="modal-header"><h3>📥 ${fmT('import_title')}</h3><button type="button" class="modal-close" aria-label="${T.close}" onclick="FamilyMap.closeImportModal()">×</button></div>
            <p>${fmT('import_desc')}</p>
            <div class="form-group"><label for="familyImportFile">${fmT('import_file')}</label><input type="file" id="familyImportFile" accept=".json" class="form-input"></div>
            <p>💡 ${fmT('import_sample').replace('{more}', fmT('family_more')).replace('{sample}', fmT('family_sample_dl'))}</p>
            <div class="btn-group"><button type="button" class="btn btn-primary" onclick="FamilyMap.executeImport()">📥 ${T.import}</button><button type="button" class="btn btn-outline" onclick="FamilyMap.closeImportModal()">${T.cancel}</button></div></div>`;
        document.body.appendChild(modal);
        focusModal(modal);
    },

    /**
     * v7.3.21: インポートモーダルを閉じる
     */
    closeImportModal() {
        const modal = document.getElementById('familyImportModal');
        if (modal) { modal.remove(); releaseModal(modal); }
    },

    /**
     * v7.3.21: JSONファイルのインポートを実行
     */
    async executeImport() {
        const fileInput = document.getElementById('familyImportFile');

        if (!fileInput.files || fileInput.files.length === 0) {
            showToast(fmT('choose_file'), 'error');
            return;
        }

        const file = fileInput.files[0];
        if (this._importing) return;   // 2度押し
        this._importing = true;

        try {
            const text = await file.text();
            const imported = JSON.parse(text);

            // 置き換える前に、画面に描けて計算に使えるかを調べる（以前は中身を替えてからエラーになり、画面と記録が食い違った）
            const birds = imported && typeof imported === 'object' ? [...GenoData.ancestors().map(k => imported[k]), ...(Array.isArray(imported.offspring) ? imported.offspring : [])].filter(b => b && typeof b === 'object') : [];
            birds.forEach(b => { delete b.position; if (typeof b.name === 'number') b.name = String(b.name); });
            const told = text => Object.assign(new Error(text), { told: true });   // 利用者に見せる文。ほかの失敗（プログラムの英語）は、そのまま出さない
            const maxOffspring = GenoData.data().maxOffspring;
            if (Array.isArray(imported?.offspring) && imported.offspring.length > maxOffspring) throw told(fmT('max_children').replace('{n}', maxOffspring));
            if (!birds.length || !this.isReadable(imported)) throw told(T.import_invalid);
            // 知らない座位名・羽色は、捨てて計算すると野生型と読まれるので、読まずに、どの個体の何かを言う
            const strange = this.strangeBirds(imported);
            if (strange.length) throw told(T.import_unreadable.replace('{birds}', () => strange.slice(0, 5).join(', ')));
            if (!await this._mayReplace()) return;

            // データをマージ（位置情報を復元）
            this.data = this.emptyFamily({ ...imported, name: imported.name || file.name.replace(/\.json$/, ''), savedAt: imported.savedAt || new Date().toISOString() });

            this.familyMode = imported.familyMode === 'fact' ? 'fact' : 'plan';
            this.targetPosition = null;
            this._clean = null;

            this.closeImportModal();
            this.renderUI();

            showToast(fmT('import_done'), 'success');
        } catch (e) {
            console.warn('[FamilyMap] import:', e);
            showToast(`${T.error}: ${e.told ? e.message : e instanceof DOMException ? T.file_unreadable : T.import_invalid}`, 'error');
        } finally { this._importing = false; }
    },

    /** 家系図1枚が、画面に描ける形か（ファイルから読むとき・控えの家系図を足すとき・開くとき） */
    isReadable(map) {
        const isRecord = v => !!v && typeof v === 'object' && !Array.isArray(v), isText = v => v === undefined || v === null || typeof v === 'string';
        const isBird = b => {
            if (!isRecord(b)) return false;
            const look = typeof b.phenotype === 'string' ? {} : b.phenotype || {};
            return isText(b.name) && isRecord(look) && ['baseColor', 'eyeColor', 'darkness'].every(k => isText(look[k])) && (!b.genotype || isRecord(b.genotype))
                && (b.sex === undefined || b.sex === null || ['male', 'female', 'unknown', ''].includes(b.sex));
        };
        if (!isRecord(map) || (map.offspring && (!Array.isArray(map.offspring) || map.offspring.length > GenoData.data().maxOffspring))) return false;
        return [...GenoData.ancestors().map(k => map[k]).filter(Boolean), ...(map.offspring || [])].every(isBird);
    },

    /** 家系図1枚の中の、読めない言葉のある個体: 「名前 (言葉, …)」の一覧 */
    strangeBirds(map) {
        return [...GenoData.ancestors().map(k => map[k]), ...(map.offspring || [])].filter(Boolean).map((b, i) => [b.name || `#${i + 1}`, this._strangeWords(b)]).filter(([, w]) => w.length).map(([n, w]) => `${n} (${w.join(', ')})`);
    },

    /** 個体の記録にある、正本に無い座位名・遺伝子型・羽色・目の色・濃さ（つづりの誤り）。あってよい欄の名前は、index.php が注入する RECORD_FIELDS */
    _strangeWords(b) {
        const colour = typeof b.phenotype === 'object' ? b.phenotype?.baseColor : LABEL_TO_KEY[b.phenotype] || b.phenotype;
        const { loci, eyes } = GenoData.data(), look = typeof b.phenotype === 'object' && b.phenotype || {}, filled = v => v !== null && v !== undefined && v !== '';
        const values = Object.entries(b.genotype || {}).filter(([k, v]) => loci[k] && filled(v) && !['unknown', '?'].includes(v) && !(typeof v === 'string' && Object.prototype.hasOwnProperty.call(loci[k].genotypes, v))).map(([k, v]) => `${k}: ${String(v).slice(0, 20)}`);
        const looks = [...(filled(look.eyeColor) && !eyes.includes(look.eyeColor) ? [`eyeColor: ${look.eyeColor.slice(0, 20)}`] : []), ...(filled(look.darkness) && !['none', 'sf', 'df', 'unknown'].includes(look.darkness) ? [`darkness: ${look.darkness.slice(0, 20)}`] : [])];
        return [...Object.keys(b.genotype || {}).filter(k => !RECORD_FIELDS.includes(k)), ...values, ...looks, ...(colour && !COLOR_MASTER[colour] && colour !== b.colourName ? [colour] : [])];   // colourName と同じなら、登録の個体の独自の名前（mapBird がそのまま入れる）
    },

    /**
     * v7.3.21: サンプルテンプレートJSONをダウンロード
     */
    downloadTemplate() {
        const isJa = (typeof LANG !== 'undefined' && LANG === 'ja');

        // サンプルデータ（最小限の家系図）
        // ssot-data:begin ダウンロード用サンプル家系図（個体の記録。表記は scripts/ssot-literal-check が正本と照合する）
        const template = {
            name: isJa ? 'サンプル家系図' : 'Sample Family Map',
            savedAt: new Date().toISOString(),
            familyMode: 'plan',
            sire: {
                sex: 'male',
                name: isJa ? '父太郎' : 'Father Taro',
                phenotype: { baseColor: 'green', eyeColor: 'black', darkness: 'none' },
                genotype: { parblue: '+aq', ino: '++', dark: 'dd', opaline: '++', cinnamon: '++' }
            },
            dam: {
                sex: 'female',
                name: isJa ? '母花子' : 'Mother Hanako',
                phenotype: { baseColor: 'aqua', eyeColor: 'black', darkness: 'none' },
                genotype: { parblue: 'aqaq', ino: '+W', dark: 'dd', opaline: '+W', cinnamon: '+W' }
            },
            sire_sire: {
                sex: 'male',
                name: isJa ? '父方祖父' : 'Paternal Grandfather',
                phenotype: { baseColor: 'green', eyeColor: 'black', darkness: 'none' },
                genotype: { parblue: '++', ino: '++' }
            },
            sire_dam: {
                sex: 'female',
                name: isJa ? '父方祖母' : 'Paternal Grandmother',
                phenotype: { baseColor: 'aqua', eyeColor: 'black', darkness: 'none' },
                genotype: { parblue: 'aqaq', ino: '+W' }
            },
            offspring: [
                {
                    sex: 'male',
                    name: isJa ? '子1（オス）' : 'Child 1 (Male)',
                    phenotype: { baseColor: 'aqua', eyeColor: 'black', darkness: 'none' },
                    genotype: { parblue: 'aqaq', ino: '++' }
                },
                {
                    sex: 'female',
                    name: isJa ? '子2（メス）' : 'Child 2 (Female)',
                    phenotype: { baseColor: 'green', eyeColor: 'black', darkness: 'none' },
                    genotype: { parblue: '+aq', ino: '+W' }
                }
            ]
        };
        // ssot-data:end

        const json = JSON.stringify(template, null, 2);
        const blob = new Blob([json], { type: 'application/json' });
        saveFile(blob, 'family_map_template.json');
    },

    /** その個体が、位置 position の子孫か祖先の位置にすでに入っていれば、その知らせの文（自分の祖先や子孫にはなれない） */
    checkCircularReference(position, dbId) {
        if (!dbId) return null;
        const child = position.startsWith('offspring_');
        const linked = Object.keys(this.data).filter(k => k === 'sire' || k === 'dam' || /^(sire|dam)_/.test(k))
            .filter(k => k !== position && (child || k.startsWith(position + '_') || position.startsWith(k + '_')));
        // 同じ子を2度入れると、別の子として数えられて推定の確信度が上がる
        (this.data.offspring || []).forEach((b, i) => { if (`offspring_${i}` !== position) linked.push(`offspring_${i}`); });
        const found = linked.find(k => this._birdAt(k)?.dbId === dbId);
        return found ? fmT('already_in').replace('{pos}', () => this.getPositionLabel(found)) : null;
    },

    /** 父・母・子がそろっている組 [子の位置, 父の位置, 母の位置]（at は位置 → 個体） */
    _trios(at) {
        const children = [...(this.data.offspring || []).map((b, i) => `offspring_${i}`), ...GenoData.ancestors().filter(p => GenoData.ancestors().includes(p + '_sire'))];
        return children.map(c => [c, ...(c.startsWith('offspring_') ? ['sire', 'dam'] : [c + '_sire', c + '_dam'])]).filter(trio => trio.every(at));
    },

    /** 親子の組が遺伝として成り立つかを genetics.php に聞く。成り立たない組の文の一覧。つながらないときは例外 */
    async _contradictions(trios, at) {
        if (!trios.length) return [];
        // 記録のまま送る。成り立つかどうかは genetics.php（家系推定と同じ観察の読み方）が決める。
        // 羽色から遺伝子型を補わない: 羽色しか分からない親は、隠れたスプリットを持ちうる
        const asRecord = (bird, sex) => ({ sex, phenotype: bird.phenotype || {}, genotype: bird.genotype || {}, fromDB: !!bird.fromDB });
        // 子の欄の子たちは、1羽ずつに加えて、そろって生まれうるかも確かめる
        const young = trios.map(([c]) => c).filter(c => c.startsWith('offspring_')), brood = young.length > 1 ? [{ sire: asRecord(at('sire'), 'male'), dam: asRecord(at('dam'), 'female'), children: young.map(c => asRecord(at(c), at(c).sex)) }] : [];
        const answer = await askServer(JSON.stringify({ action: 'checkConsistency', broods: brood,
            trios: trios.map(([c, s, d]) => ({ sire: asRecord(at(s), 'male'), dam: asRecord(at(d), 'female'), child: asRecord(at(c), at(c).sex) })) }));
        if (!answer.success) throw new Error(answer.error);
        const name = l => (LOCI_MASTER[l]?.name || {})[LANG === 'ja' ? 'ja' : 'en'] || l;
        const together = (answer.broods[0] || []).length ? [{ possible: false, text: broodText(young.map(c => ({ ...at(c), name: at(c).name || this.getPositionLabel(c) })), { ...at('sire'), name: at('sire').name || T.sire }, { ...at('dam'), name: at('dam').name || T.dam }, answer.broods[0]) }] : [];
        return [...answer.results.map((r, i) => r.consistent === false && { child: trios[i][0].startsWith('offspring_') ? trios[i][0] : null, possible: r.loci.every(l => (r.nonPenetranceLoci || []).includes(l)), text: `${T.fam_inconsistent}: ${this.getPositionLabel(trios[i][0])}${at(trios[i][0]).name ? ` (${at(trios[i][0]).name})` : ''} – ${(r.loci || []).map(name).join(', ')}`
            + ((r.nonPenetranceLoci || []).length ? ` (ℹ️ ${T.fam_non_penetrance})` : '') }).filter(Boolean), ...together];
    },

    /** これから保存する個体を position に置いたとき、その親とも子とも成り立つか。成り立たなければ { text, possible: 不完全浸透で説明がつく }（親を後から入れても確かめる） */
    async checkGeneticConsistency(position, bird) {
        const at = p => (p === position ? bird : this._birdAt(p)), trios = this._trios(at);
        if (position.startsWith('offspring_') && !this._birdAt(position) && at('sire') && at('dam')) trios.push([position, 'sire', 'dam']);
        try { return (await this._contradictions(trios.filter(t => t.includes(position) || (position.startsWith('offspring_') && t[0].startsWith('offspring_'))), at).then(list => list.filter(x => !x.child || x.child === position || !position.startsWith('offspring_'))))[0] || null; }
        catch (error) {
            console.error('Consistency check API error:', error);
            // つながらないときも記録はできる。ただし、確かめていないことは伝える
            showToast(T.fam_check_skipped, 'info');
            return null;
        }
    },

    /** 登録・自動配置・ファイルから入れた親子の矛盾を、家系図の上に出す（記録そのものなので、断らずに知らせる） */
    _conflictKey: '[]',
    _conflictTexts: [],
    async showConflicts() {
        const at = p => this._birdAt(p), trios = this.readOnly ? [] : this._trios(at), key = JSON.stringify(trios.map(t => t.map(p => [at(p).sex, at(p).phenotype, at(p).genotype])));
        const show = () => { const el = document.getElementById('fmapConflicts'); if (el) el.innerHTML = this._conflictTexts.length ? `<div class="warning-box">${this._conflictTexts.map(x => `<div>⛔ ${escapeHtml(x)}</div>`).join('')}</div>` : ''; };
        if (key === this._conflictKey) return show();
        this._conflictKey = key; this._conflictTexts = [];
        let texts = [];
        try { texts = (await this._contradictions(trios, at)).map(x => x.text); } catch (e) {   // 確かめられなかったことを言い、次に描くときに聞き直す
            if (this._conflictKey !== key) return;
            this._conflictKey = '';
            const el = document.getElementById('fmapConflicts');
            if (el) el.innerHTML = `<div class="warning-box">❓ ${escapeHtml(T.trio_unchecked.replace('{reason}', () => askFailure(e)))}</div>`;
            return;
        }
        if (this._conflictKey !== key) return;
        this._conflictTexts = texts;
        show();
    },
};

FamilyMap.data = FamilyMap.emptyFamily();

document.addEventListener('DOMContentLoaded', () => { if (document.getElementById('familyMapContainer')) FamilyMap.init(); });
