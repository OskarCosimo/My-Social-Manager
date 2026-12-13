// my_wysiwyg_i18n.js

/**
 * my_wysiwyg_i18n.js
 * i18n dictionary for My WYSIWYG
 * Supports 20 Languages
 */
const MyWysiwygI18n = {
    // 1. English
    en: {
        heading: 'Heading', paragraph: 'Paragraph', quote: 'Quote',
        fontName: 'Font Family', fontSize: 'Font Size', foreColor: 'Text Color', hiliteColor: 'Highlight Color',
        bold: 'Bold', italic: 'Italic', underline: 'Underline', strikeThrough: 'Strikethrough', removeFormat: 'Clear Formatting',
        alignLeft: 'Align Left', alignCenter: 'Align Center', alignRight: 'Align Right', alignJustify: 'Justify',
        ul: 'Unordered List', ol: 'Ordered List', blockquote: 'Blockquote',
        link: 'Insert Link', editLink: 'Edit Link', removeLink: 'Unlink',
        linkText: 'Link Text', openInNewTab: 'Open in new tab',
        image: 'Insert Image', altText: 'Alt Text', uploadImage: 'Upload Image',
        video: 'Insert Video', emoji: 'Emoji',
        code: 'Insert Code Block', hr: 'Horizontal Rule',
        undo: 'Undo', redo: 'Redo', fullscreen: 'Fullscreen', html: 'Source Code (HTML)',
        expand: 'Toggle Toolbar', chars: 'Characters', words: 'Words', limitReached: 'Character limit reached!',
        insert: 'Insert', save: 'Save', cancel: 'Cancel'
    },
    // 2. Italian
    it: {
        heading: 'Intestazione', paragraph: 'Paragrafo', quote: 'Citazione',
        fontName: 'Tipo di Carattere', fontSize: 'Dimensione Testo', foreColor: 'Colore Testo', hiliteColor: 'Colore Evidenziazione',
        bold: 'Grassetto', italic: 'Corsivo', underline: 'Sottolineato', strikeThrough: 'Barrato', removeFormat: 'Rimuovi Formattazione',
        alignLeft: 'Allinea a Sinistra', alignCenter: 'Allinea al Centro', alignRight: 'Allinea a Destra', alignJustify: 'Giustifica',
        ul: 'Elenco Puntato', ol: 'Elenco Numerato', blockquote: 'Citazione',
        link: 'Inserisci Link', editLink: 'Modifica Link', removeLink: 'Rimuovi Link',
        linkText: 'Testo del Link', openInNewTab: 'Apri in una nuova scheda',
        image: 'Inserisci Immagine', altText: 'Testo Alternativo', uploadImage: 'Carica Immagine',
        video: 'Inserisci Video', emoji: 'Emoji',
        code: 'Inserisci Blocco Codice', hr: 'Linea Orizzontale',
        undo: 'Annulla', redo: 'Ripeti', fullscreen: 'Schermo Intero', html: 'Sorgente (HTML)',
        expand: 'Espandi Barra', chars: 'Caratteri', words: 'Parole', limitReached: 'Limite caratteri raggiunto!',
        insert: 'Inserisci', save: 'Salva', cancel: 'Annulla'
    },
    // 3. Spanish
    es: {
        heading: 'Encabezado', paragraph: 'Párrafo', quote: 'Cita',
        fontName: 'Fuente', fontSize: 'Tamaño de fuente', foreColor: 'Color del texto', hiliteColor: 'Color de resaltado',
        bold: 'Negrita', italic: 'Cursiva', underline: 'Subrayado', strikeThrough: 'Tachado', removeFormat: 'Limpiar formato',
        alignLeft: 'Alinear a la izquierda', alignCenter: 'Centrar', alignRight: 'Alinear a la derecha', alignJustify: 'Justificar',
        ul: 'Lista de viñetas', ol: 'Lista numerada', blockquote: 'Cita en bloque',
        link: 'Insertar enlace', editLink: 'Editar enlace', removeLink: 'Quitar enlace',
        linkText: 'Texto del enlace', openInNewTab: 'Abrir en nueva pestaña',
        image: 'Insertar imagen', altText: 'Texto alternativo', uploadImage: 'Subir imagen',
        video: 'Insertar video', emoji: 'Emoji',
        code: 'Insertar código', hr: 'Línea horizontal',
        undo: 'Deshacer', redo: 'Rehacer', fullscreen: 'Pantalla completa', html: 'Código fuente (HTML)',
        expand: 'Expandir barra', chars: 'Caracteres', words: 'Palabras', limitReached: '¡Límite de caracteres alcanzado!',
        insert: 'Insertar', save: 'Guardar', cancel: 'Cancelar'
    },
    // 4. French
    fr: {
        heading: 'Titre', paragraph: 'Paragraphe', quote: 'Citation',
        fontName: 'Police', fontSize: 'Taille de police', foreColor: 'Couleur du texte', hiliteColor: 'Couleur de surbrillance',
        bold: 'Gras', italic: 'Italique', underline: 'Souligné', strikeThrough: 'Barré', removeFormat: 'Effacer la mise en forme',
        alignLeft: 'Aligner à gauche', alignCenter: 'Centrer', alignRight: 'Aligner à droite', alignJustify: 'Justifier',
        ul: 'Liste à puces', ol: 'Liste numérotée', blockquote: 'Bloc de citation',
        link: 'Insérer un lien', editLink: 'Modifier le lien', removeLink: 'Supprimer le lien',
        linkText: 'Texte du lien', openInNewTab: 'Ouvrir dans un nouvel onglet',
        image: 'Insérer une image', altText: 'Texte alternatif', uploadImage: 'Téléverser une image',
        video: 'Insérer une vidéo', emoji: 'Emoji',
        code: 'Insérer un bloc de code', hr: 'Ligne horizontale',
        undo: 'Annuler', redo: 'Rétablir', fullscreen: 'Plein écran', html: 'Code source (HTML)',
        expand: 'Développer la barre', chars: 'Caractères', words: 'Mots', limitReached: 'Limite de caractères atteinte !',
        insert: 'Insérer', save: 'Enregistrer', cancel: 'Annuler'
    },
    // 5. German
    de: {
        heading: 'Überschrift', paragraph: 'Absatz', quote: 'Zitat',
        fontName: 'Schriftart', fontSize: 'Schriftgröße', foreColor: 'Textfarbe', hiliteColor: 'Hervorhebungsfarbe',
        bold: 'Fett', italic: 'Kursiv', underline: 'Unterstrichen', strikeThrough: 'Durchgestrichen', removeFormat: 'Formatierung entfernen',
        alignLeft: 'Linksbündig', alignCenter: 'Zentriert', alignRight: 'Rechtsbündig', alignJustify: 'Blocksatz',
        ul: 'Aufzählungszeichen', ol: 'Nummerierte Liste', blockquote: 'Zitatblock',
        link: 'Link einfügen', editLink: 'Link bearbeiten', removeLink: 'Link entfernen',
        linkText: 'Linktext', openInNewTab: 'In neuem Tab öffnen',
        image: 'Bild einfügen', altText: 'Alternativtext', uploadImage: 'Bild hochladen',
        video: 'Video einfügen', emoji: 'Emoji',
        code: 'Codeblock einfügen', hr: 'Horizontale Linie',
        undo: 'Rückgängig', redo: 'Wiederholen', fullscreen: 'Vollbild', html: 'Quellcode (HTML)',
        expand: 'Symbolleiste erweitern', chars: 'Zeichen', words: 'Wörter', limitReached: 'Zeichenlimit erreicht!',
        insert: 'Einfügen', save: 'Speichern', cancel: 'Abbrechen'
    },
    // 6. Portuguese
    pt: {
        heading: 'Título', paragraph: 'Parágrafo', quote: 'Citação',
        fontName: 'Fonte', fontSize: 'Tamanho da fonte', foreColor: 'Cor do texto', hiliteColor: 'Cor de destaque',
        bold: 'Negrito', italic: 'Itálico', underline: 'Sublinhado', strikeThrough: 'Tachado', removeFormat: 'Limpar formatação',
        alignLeft: 'Alinhar à esquerda', alignCenter: 'Centralizar', alignRight: 'Alinhar à direita', alignJustify: 'Justificar',
        ul: 'Lista de marcadores', ol: 'Lista numerada', blockquote: 'Citação',
        link: 'Inserir link', editLink: 'Editar link', removeLink: 'Remover link',
        linkText: 'Texto do link', openInNewTab: 'Abrir em nova aba',
        image: 'Inserir imagem', altText: 'Texto alternativo', uploadImage: 'Enviar imagem',
        video: 'Inserir vídeo', emoji: 'Emoji',
        code: 'Inserir bloco de código', hr: 'Linha horizontal',
        undo: 'Desfazer', redo: 'Refazer', fullscreen: 'Tela cheia', html: 'Código-fonte (HTML)',
        expand: 'Expandir barra', chars: 'Caracteres', words: 'Palavras', limitReached: 'Limite de caracteres atingido!',
        insert: 'Inserir', save: 'Salvar', cancel: 'Cancelar'
    },
    // 7. Russian
    ru: {
        heading: 'Заголовок', paragraph: 'Абзац', quote: 'Цитата',
        fontName: 'Шрифт', fontSize: 'Размер шрифта', foreColor: 'Цвет текста', hiliteColor: 'Цвет выделения',
        bold: 'Жирный', italic: 'Курсив', underline: 'Подчеркнутый', strikeThrough: 'Зачеркнутый', removeFormat: 'Очистить формат',
        alignLeft: 'По левому краю', alignCenter: 'По центру', alignRight: 'По правому краю', alignJustify: 'По ширине',
        ul: 'Маркированный список', ol: 'Нумерованный список', blockquote: 'Цитата',
        link: 'Вставить ссылку', editLink: 'Редактировать ссылку', removeLink: 'Удалить ссылку',
        linkText: 'Текст ссылки', openInNewTab: 'Открыть в новой вкладке',
        image: 'Вставить изображение', altText: 'Альтернативный текст', uploadImage: 'Загрузить изображение',
        video: 'Вставить видео', emoji: 'Эмодзи',
        code: 'Вставить код', hr: 'Горизонтальная линия',
        undo: 'Отменить', redo: 'Повторить', fullscreen: 'На весь экран', html: 'Исходный код (HTML)',
        expand: 'Развернуть панель', chars: 'Символы', words: 'Слова', limitReached: 'Достигнут лимит символов!',
        insert: 'Вставить', save: 'Сохранить', cancel: 'Отмена'
    },
    // 8. Chinese (Simplified)
    zh: {
        heading: '标题', paragraph: '段落', quote: '引用',
        fontName: '字体', fontSize: '字体大小', foreColor: '文本颜色', hiliteColor: '背景高亮',
        bold: '粗体', italic: '斜体', underline: '下划线', strikeThrough: '删除线', removeFormat: '清除格式',
        alignLeft: '左对齐', alignCenter: '居中', alignRight: '右对齐', alignJustify: '两端对齐',
        ul: '无序列表', ol: '有序列表', blockquote: '引用块',
        link: '插入链接', editLink: '编辑链接', removeLink: '取消链接',
        linkText: '链接文本', openInNewTab: '在新标签页中打开',
        image: '插入图片', altText: '替代文本', uploadImage: '上传图片',
        video: '插入视频', emoji: '表情符号',
        code: '插入代码块', hr: '水平线',
        undo: '撤销', redo: '重做', fullscreen: '全屏', html: '源代码 (HTML)',
        expand: '展开工具栏', chars: '字符', words: '字数', limitReached: '达到字符限制！',
        insert: '插入', save: '保存', cancel: '取消'
    },
    // 9. Japanese
    ja: {
        heading: '見出し', paragraph: '段落', quote: '引用',
        fontName: 'フォント', fontSize: 'フォントサイズ', foreColor: 'テキストの色', hiliteColor: 'ハイライト色',
        bold: '太字', italic: '斜体', underline: '下線', strikeThrough: '取り消し線', removeFormat: '書式をクリア',
        alignLeft: '左揃え', alignCenter: '中央揃え', alignRight: '右揃え', alignJustify: '両端揃え',
        ul: '箇条書き', ol: '番号付きリスト', blockquote: '引用ブロック',
        link: 'リンクを挿入', editLink: 'リンクを編集', removeLink: 'リンクを解除',
        linkText: 'リンクテキスト', openInNewTab: '新しいタブで開く',
        image: '画像を挿入', altText: '代替テキスト', uploadImage: '画像をアップロード',
        video: '動画を挿入', emoji: '絵文字',
        code: 'コードブロックを挿入', hr: '水平線',
        undo: '元に戻す', redo: 'やり直し', fullscreen: '全画面', html: 'ソースコード (HTML)',
        expand: 'ツールバーを展開', chars: '文字', words: '単語', limitReached: '文字数制限に達しました！',
        insert: '挿入', save: '保存', cancel: 'キャンセル'
    },
    // 10. Arabic
    ar: {
        heading: 'عنوان', paragraph: 'فقرة', quote: 'اقتباس',
        fontName: 'الخط', fontSize: 'حجم الخط', foreColor: 'لون النص', hiliteColor: 'لون التمييز',
        bold: 'غامق', italic: 'مائل', underline: 'تسطير', strikeThrough: 'يتوسطه خط', removeFormat: 'مسح التنسيق',
        alignLeft: 'محاذاة لليسار', alignCenter: 'توسيط', alignRight: 'محاذاة لليمين', alignJustify: 'ضبط',
        ul: 'قائمة نقطية', ol: 'قائمة رقمية', blockquote: 'اقتباس',
        link: 'إدراج رابط', editLink: 'تحرير الرابط', removeLink: 'إزالة الرابط',
        linkText: 'نص الرابط', openInNewTab: 'فتح في علامة تبويب جديدة',
        image: 'إدراج صورة', altText: 'النص البديل', uploadImage: 'رفع صورة',
        video: 'إدراج فيديو', emoji: 'رموز تعبيرية',
        code: 'إدراج كود', hr: 'خط أفقي',
        undo: 'تراجع', redo: 'إعادة', fullscreen: 'ملء الشاشة', html: 'شفرة المصدر (HTML)',
        expand: 'توسيع شريط الأدوات', chars: 'أحرف', words: 'كلمات', limitReached: 'تم الوصول إلى الحد الأقصى للأحرف!',
        insert: 'إدراج', save: 'حفظ', cancel: 'إلغاء'
    },
    // 11. Hindi
    hi: {
        heading: 'शीर्षक', paragraph: 'अनुच्छेद', quote: 'उद्धरण',
        fontName: 'फ़ॉन्ट', fontSize: 'फ़ॉन्ट का आकार', foreColor: 'पाठ का रंग', hiliteColor: 'हाइलाइट रंग',
        bold: 'बोल्ड', italic: 'इटैलिक', underline: 'अंडरलाइन', strikeThrough: 'स्ट्राइकथ्रू', removeFormat: 'फ़ॉर्मेटिंग साफ़ करें',
        alignLeft: 'बाएँ संरेखित करें', alignCenter: 'केंद्र', alignRight: 'दाएँ संरेखित करें', alignJustify: 'जस्टिफ़ाई',
        ul: 'बुलेट सूची', ol: 'क्रमांकित सूची', blockquote: 'उद्धरण ब्लॉक',
        link: 'लिंक डालें', editLink: 'लिंक संपादित करें', removeLink: 'लिंक हटाएं',
        linkText: 'लिंक पाठ', openInNewTab: 'नए टैब में खोलें',
        image: 'छवि डालें', altText: 'वैकल्पिक पाठ', uploadImage: 'छवि अपलोड करें',
        video: 'वीडियो डालें', emoji: 'इमोजी',
        code: 'कोड ब्लॉक डालें', hr: 'क्षैतिज रेखा',
        undo: 'पूर्ववत करें', redo: 'फिर से करें', fullscreen: 'पूर्ण स्क्रीन', html: 'स्रोत कोड (HTML)',
        expand: 'टूलबार का विस्तार करें', chars: 'वर्ण', words: 'शब्द', limitReached: 'वर्ण सीमा पार हो गई!',
        insert: 'डालें', save: 'सहेजें', cancel: 'रद्द करें'
    },
    // 12. Korean
    ko: {
        heading: '제목', paragraph: '단락', quote: '인용',
        fontName: '글꼴', fontSize: '글꼴 크기', foreColor: '텍스트 색상', hiliteColor: '배경 강조색',
        bold: '굵게', italic: '기울임꼴', underline: '밑줄', strikeThrough: '취소선', removeFormat: '서식 지우기',
        alignLeft: '왼쪽 정렬', alignCenter: '가운데 정렬', alignRight: '오른쪽 정렬', alignJustify: '양쪽 맞춤',
        ul: '글머리 기호', ol: '번호 매기기', blockquote: '인용구',
        link: '링크 삽입', editLink: '링크 수정', removeLink: '링크 제거',
        linkText: '링크 텍스트', openInNewTab: '새 탭에서 열기',
        image: '이미지 삽입', altText: '대체 텍스트', uploadImage: '이미지 업로드',
        video: '동영상 삽입', emoji: '이모티콘',
        code: '코드 블록 삽입', hr: '가로줄',
        undo: '실행 취소', redo: '다시 실행', fullscreen: '전체 화면', html: '소스 코드 (HTML)',
        expand: '도구 모음 확장', chars: '문자', words: '단어', limitReached: '문자 제한에 도달했습니다!',
        insert: '삽입', save: '저장', cancel: '취소'
    },
    // 13. Turkish
    tr: {
        heading: 'Başlık', paragraph: 'Paragraf', quote: 'Alıntı',
        fontName: 'Yazı Tipi', fontSize: 'Boyut', foreColor: 'Metin Rengi', hiliteColor: 'Vurgu Rengi',
        bold: 'Kalın', italic: 'İtalik', underline: 'Altı Çizili', strikeThrough: 'Üstü Çizili', removeFormat: 'Biçimlendirmeyi Temizle',
        alignLeft: 'Sola Hizala', alignCenter: 'Ortala', alignRight: 'Sağa Hizala', alignJustify: 'İki Yana Yasla',
        ul: 'Madde İşaretleri', ol: 'Numaralandırma', blockquote: 'Alıntı Bloğu',
        link: 'Bağlantı Ekle', editLink: 'Bağlantıyı Düzenle', removeLink: 'Bağlantıyı Kaldır',
        linkText: 'Bağlantı Metni', openInNewTab: 'Yeni sekmede aç',
        image: 'Resim Ekle', altText: 'Alternatif Metin', uploadImage: 'Resim Yükle',
        video: 'Video Ekle', emoji: 'Emoji',
        code: 'Kod Ekle', hr: 'Yatay Çizgi',
        undo: 'Geri Al', redo: 'Yinele', fullscreen: 'Tam Ekran', html: 'Kaynak Kodu (HTML)',
        expand: 'Araç Çubuğunu Genişlet', chars: 'Karakter', words: 'Kelime', limitReached: 'Karakter sınırına ulaşıldı!',
        insert: 'Ekle', save: 'Kaydet', cancel: 'İptal'
    },
    // 14. Dutch
    nl: {
        heading: 'Kop', paragraph: 'Alinea', quote: 'Citaat',
        fontName: 'Lettertype', fontSize: 'Tekengrootte', foreColor: 'Tekstkleur', hiliteColor: 'Markeerkleur',
        bold: 'Vet', italic: 'Cursief', underline: 'Onderstreept', strikeThrough: 'Doorhalen', removeFormat: 'Opmaak wissen',
        alignLeft: 'Links uitlijnen', alignCenter: 'Centreren', alignRight: 'Rechts uitlijnen', alignJustify: 'Uitvullen',
        ul: 'Opsommingstekens', ol: 'Genummerde lijst', blockquote: 'Citaatblok',
        link: 'Link invoegen', editLink: 'Link bewerken', removeLink: 'Link verwijderen',
        linkText: 'Linktekst', openInNewTab: 'Openen in nieuw tabblad',
        image: 'Afbeelding invoegen', altText: 'Alternatieve tekst', uploadImage: 'Afbeelding uploaden',
        video: 'Video invoegen', emoji: 'Emoji',
        code: 'Codeblok invoegen', hr: 'Horizontale lijn',
        undo: 'Ongedaan maken', redo: 'Opnieuw uitvoeren', fullscreen: 'Volledig scherm', html: 'Broncode (HTML)',
        expand: 'Werkbalk uitvouwen', chars: 'Tekens', words: 'Woorden', limitReached: 'Tekenlimiet bereikt!',
        insert: 'Invoegen', save: 'Opslaan', cancel: 'Annuleren'
    },
    // 15. Polish
    pl: {
        heading: 'Nagłówek', paragraph: 'Akapit', quote: 'Cytat',
        fontName: 'Czcionka', fontSize: 'Rozmiar czcionki', foreColor: 'Kolor tekstu', hiliteColor: 'Kolor wyróżnienia',
        bold: 'Pogrubienie', italic: 'Kursywa', underline: 'Podkreślenie', strikeThrough: 'Przekreślenie', removeFormat: 'Wyczyść formatowanie',
        alignLeft: 'Wyrównaj do lewej', alignCenter: 'Wyśrodkuj', alignRight: 'Wyrównaj do prawej', alignJustify: 'Wyjustuj',
        ul: 'Lista wypunktowana', ol: 'Lista numerowana', blockquote: 'Blok cytatu',
        link: 'Wstaw link', editLink: 'Edytuj link', removeLink: 'Usuń link',
        linkText: 'Tekst linku', openInNewTab: 'Otwórz w nowej karcie',
        image: 'Wstaw obraz', altText: 'Tekst alternatywny', uploadImage: 'Prześlij obraz',
        video: 'Wstaw wideo', emoji: 'Emoji',
        code: 'Wstaw kod', hr: 'Linia pozioma',
        undo: 'Cofnij', redo: 'Ponów', fullscreen: 'Pełny ekran', html: 'Kod źródłowy (HTML)',
        expand: 'Rozwiń pasek', chars: 'Znaki', words: 'Słowa', limitReached: 'Osiągnięto limit znaków!',
        insert: 'Wstaw', save: 'Zapisz', cancel: 'Anuluj'
    },
    // 16. Indonesian
    id: {
        heading: 'Judul', paragraph: 'Paragraf', quote: 'Kutipan',
        fontName: 'Font', fontSize: 'Ukuran Font', foreColor: 'Warna Teks', hiliteColor: 'Warna Sorotan',
        bold: 'Tebal', italic: 'Miring', underline: 'Garis Bawah', strikeThrough: 'Coret', removeFormat: 'Hapus Format',
        alignLeft: 'Rata Kiri', alignCenter: 'Rata Tengah', alignRight: 'Rata Kanan', alignJustify: 'Rata Kiri Kanan',
        ul: 'Daftar Tak Berurutan', ol: 'Daftar Berurutan', blockquote: 'Blok Kutipan',
        link: 'Sisipkan Tautan', editLink: 'Edit Tautan', removeLink: 'Hapus Tautan',
        linkText: 'Teks Tautan', openInNewTab: 'Buka di tab baru',
        image: 'Sisipkan Gambar', altText: 'Teks Alternatif', uploadImage: 'Unggah Gambar',
        video: 'Sisipkan Video', emoji: 'Emoji',
        code: 'Sisipkan Kode', hr: 'Garis Horizontal',
        undo: 'Batal', redo: 'Ulangi', fullscreen: 'Layar Penuh', html: 'Kode Sumber (HTML)',
        expand: 'Perluas Bilah Alat', chars: 'Karakter', words: 'Kata', limitReached: 'Batas karakter tercapai!',
        insert: 'Sisipkan', save: 'Simpan', cancel: 'Batal'
    },
    // 17. Vietnamese
    vi: {
        heading: 'Tiêu đề', paragraph: 'Đoạn văn', quote: 'Trích dẫn',
        fontName: 'Phông chữ', fontSize: 'Cỡ chữ', foreColor: 'Màu chữ', hiliteColor: 'Màu nổi bật',
        bold: 'In đậm', italic: 'In nghiêng', underline: 'Gạch chân', strikeThrough: 'Gạch ngang', removeFormat: 'Xóa định dạng',
        alignLeft: 'Căn trái', alignCenter: 'Căn giữa', alignRight: 'Căn phải', alignJustify: 'Căn đều',
        ul: 'Danh sách dấu đầu dòng', ol: 'Danh sách được đánh số', blockquote: 'Khối trích dẫn',
        link: 'Chèn liên kết', editLink: 'Sửa liên kết', removeLink: 'Xóa liên kết',
        linkText: 'Văn bản liên kết', openInNewTab: 'Mở trong tab mới',
        image: 'Chèn hình ảnh', altText: 'Văn bản thay thế', uploadImage: 'Tải ảnh lên',
        video: 'Chèn video', emoji: 'Biểu tượng cảm xúc',
        code: 'Chèn mã', hr: 'Đường ngang',
        undo: 'Hoàn tác', redo: 'Làm lại', fullscreen: 'Toàn màn hình', html: 'Mã nguồn (HTML)',
        expand: 'Mở rộng thanh công cụ', chars: 'Ký tự', words: 'Từ', limitReached: 'Đã đạt giới hạn ký tự!',
        insert: 'Chèn', save: 'Lưu', cancel: 'Hủy'
    },
    // 18. Thai
    th: {
        heading: 'หัวเรื่อง', paragraph: 'ย่อหน้า', quote: 'อ้างอิง',
        fontName: 'แบบอักษร', fontSize: 'ขนาดอักษร', foreColor: 'สีข้อความ', hiliteColor: 'สีเน้นข้อความ',
        bold: 'ตัวหนา', italic: 'ตัวเอียง', underline: 'ขีดเส้นใต้', strikeThrough: 'ขีดฆ่า', removeFormat: 'ล้างการจัดรูปแบบ',
        alignLeft: 'จัดชิดซ้าย', alignCenter: 'จัดกึ่งกลาง', alignRight: 'จัดชิดขวา', alignJustify: 'จัดเต็มขอบ',
        ul: 'รายการสัญลักษณ์', ol: 'รายการตัวเลข', blockquote: 'บล็อกอ้างอิง',
        link: 'แทรกลิงก์', editLink: 'แก้ไขลิงก์', removeLink: 'เอาลิงก์ออก',
        linkText: 'ข้อความลิงก์', openInNewTab: 'เปิดในแท็บใหม่',
        image: 'แทรกรูปภาพ', altText: 'ข้อความสำรอง', uploadImage: 'อัปโหลดรูปภาพ',
        video: 'แทรกวิดีโอ', emoji: 'อีโมจิ',
        code: 'แทรกโค้ด', hr: 'เส้นแนวนอน',
        undo: 'เลิกทำ', redo: 'ทำซ้ำ', fullscreen: 'เต็มหน้าจอ', html: 'ซอร์สโค้ด (HTML)',
        expand: 'ขยายแถบเครื่องมือ', chars: 'ตัวอักษร', words: 'คำ', limitReached: 'ถึงขีดจำกัดตัวอักษรแล้ว!',
        insert: 'แทรก', save: 'บันทึก', cancel: 'ยกเลิก'
    },
    // 19. Greek
    el: {
        heading: 'Επικεφαλίδα', paragraph: 'Παράγραφος', quote: 'Παράθεση',
        fontName: 'Γραμματοσειρά', fontSize: 'Μέγεθος', foreColor: 'Χρώμα κειμένου', hiliteColor: 'Χρώμα επισήμανσης',
        bold: 'Έντονα', italic: 'Πλάγια', underline: 'Υπογράμμιση', strikeThrough: 'Διακριτή διαγραφή', removeFormat: 'Εκκαθάριση μορφοποίησης',
        alignLeft: 'Στοίχιση αριστερά', alignCenter: 'Κέντρο', alignRight: 'Στοίχιση δεξιά', alignJustify: 'Πλήρης στοίχιση',
        ul: 'Λίστα με κουκκίδες', ol: 'Αριθμημένη λίστα', blockquote: 'Παράθεση',
        link: 'Εισαγωγή συνδέσμου', editLink: 'Επεξεργασία συνδέσμου', removeLink: 'Αφαίρεση συνδέσμου',
        linkText: 'Κείμενο συνδέσμου', openInNewTab: 'Άνοιγμα σε νέα καρτέλα',
        image: 'Εισαγωγή εικόνας', altText: 'Εναλλακτικό κείμενο', uploadImage: 'Μεταφόρτωση εικόνας',
        video: 'Εισαγωγή βίντεο', emoji: 'Emoji',
        code: 'Εισαγωγή κώδικα', hr: 'Οριζόντια γραμμή',
        undo: 'Αναίρεση', redo: 'Ακύρωση αναίρεσης', fullscreen: 'Πλήρης οθόνη', html: 'Πηγαίος κώδικας (HTML)',
        expand: 'Ανάπτυξη γραμμής εργαλείων', chars: 'Χαρακτήρες', words: 'Λέξεις', limitReached: 'Φτάσατε το όριο χαρακτήρων!',
        insert: 'Εισαγωγή', save: 'Αποθήκευση', cancel: 'Ακύρωση'
    },
    // 20. Bengali
    bn: {
        heading: 'শিরোনাম', paragraph: 'অনুচ্ছেদ', quote: 'উদ্ধৃতি',
        fontName: 'ফন্ট', fontSize: 'ফন্টের আকার', foreColor: 'পাঠ্যের রঙ', hiliteColor: 'হাইলাইট রঙ',
        bold: 'গাঢ়', italic: 'ইটালিক', underline: 'আন্ডারলাইন', strikeThrough: 'স্ট্রাইকথ্রু', removeFormat: 'ফরম্যাটিং মুছুন',
        alignLeft: 'বামে সারিবদ্ধ করুন', alignCenter: 'কেন্দ্রে', alignRight: 'ডানে সারিবদ্ধ করুন', alignJustify: 'জাস্টিফাই',
        ul: 'বুলেটেড তালিকা', ol: 'নম্বরযুক্ত তালিকা', blockquote: 'উদ্ধৃতি ব্লক',
        link: 'লিঙ্ক সন্নিবেশ করুন', editLink: 'লিঙ্ক সম্পাদনা করুন', removeLink: 'লিঙ্ক সরান',
        linkText: 'লিঙ্ক পাঠ্য', openInNewTab: 'নতুন ট্যাবে খুলুন',
        image: 'ছবি সন্নিবেশ করুন', altText: 'বিকল্প পাঠ্য', uploadImage: 'ছবি আপলোড করুন',
        video: 'ভিডিও সন্নিবেশ করুন', emoji: 'ইমোজি',
        code: 'কোড ব্লক সন্নিবেশ করুন', hr: 'অনুভূমিক রেখা',
        undo: 'পূর্বাবস্থায় ফেরান', redo: 'পুনরায় করুন', fullscreen: 'পূর্ণ স্ক্রিন', html: 'সোর্স কোড (HTML)',
        expand: 'টুলবার প্রসারিত করুন', chars: 'অক্ষর', words: 'শব্দ', limitReached: 'অক্ষরের সীমা পৌঁছেছে!',
        insert: 'সন্নিবেশ করুন', save: 'সংরক্ষণ করুন', cancel: 'বাতিল করুন'
    }
};