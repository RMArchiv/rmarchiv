/**
 * This configuration was generated using the CKEditor 5 Builder. You can modify it anytime using this link:
 * https://ckeditor.com/ckeditor-5/builder/#installation/NoNgNARATAdArDADBSBGRAWEBmEBORbTAdmIA4cdiQNEDtdi5tjsCyy8MC4RlIApgDsUiMMFRgxYyTIC6gslGwAzEMQhygA=
 */

import {
	ClassicEditor,
	Autoformat,

	BlockQuote,
	Bold,
	Code,
	CodeBlock,
	Essentials,
	Heading,
	HorizontalLine,
	ImageBlock,
	ImageCaption,
	ImageEditing,
	ImageInline,
	ImageResize,
	ImageStyle,
	ImageTextAlternative,
	ImageToolbar,
	ImageUpload,
	ImageUtils,
	Italic,
	Link,
	List,
	ListProperties,
	Markdown,
	Paragraph,
	PasteFromMarkdownExperimental,
	PasteFromOffice,
	PlainTableOutput,
    SimpleUploadAdapter,
	Strikethrough,
	Table,
	TableCaption,
	TableCellProperties,
	TableColumnResize,
	TableLayout,
	TableProperties,
	TableToolbar,
	TodoList,
	Underline
} from 'ckeditor5';

import 'ckeditor5/ckeditor5.css';

import '../css/ckeditor.css';

/**
 * Create a free account with a trial: https://portal.ckeditor.com/checkout?plan=free
 */
const LICENSE_KEY = 'GPL'; // or <YOUR_LICENSE_KEY>.

export const ckEditorConfig = {
	toolbar: {
		items: [
            'undo',
			'redo',
            '|',
			'heading',
			'|',
			'bold',
			'italic',
			'underline',
			'strikethrough',
			'code',
			'|',
			'link',
			'imageUpload',
			'|',
			// 'insertTable',
			// 'insertTableLayout',
			'horizontalLine',
			'blockQuote',
			'codeBlock',
			'|',
			'bulletedList',
			'numberedList',
			'todoList'
		],
		// Wrap the toolbar instead of allowing an intrinsic-width row during viewport resize.
		shouldNotGroupWhenFull: true
	},
	plugins: [

		Autoformat,
		BlockQuote,
		Bold,
		Code,
		CodeBlock,
		Essentials,
		Heading,
		HorizontalLine,
		ImageBlock,
		ImageCaption,
		ImageEditing,
		ImageInline,
		ImageResize,
		ImageStyle,
		ImageTextAlternative,
		ImageToolbar,
		ImageUpload,
		ImageUtils,
		Italic,
		Link,
		List,
		ListProperties,
		Markdown,
		Paragraph,
		PasteFromMarkdownExperimental,
		PasteFromOffice,
		// PlainTableOutput,
        SimpleUploadAdapter,
		Strikethrough,
		// Table,
		// TableCaption,
		// TableCellProperties,
		// TableColumnResize,
		// TableLayout,
		// TableProperties,
		// TableToolbar,
		TodoList,
		Underline
	],
	heading: {
		options: [
			{
				model: 'paragraph',
				title: 'Paragraph',
				class: 'ck-heading_paragraph'
			},
			{
				model: 'heading1',
				view: 'h1',
				title: 'Heading 1',
				class: 'ck-heading_heading1'
			},
			{
				model: 'heading2',
				view: 'h2',
				title: 'Heading 2',
				class: 'ck-heading_heading2'
			},
			{
				model: 'heading3',
				view: 'h3',
				title: 'Heading 3',
				class: 'ck-heading_heading3'
			},
			{
				model: 'heading4',
				view: 'h4',
				title: 'Heading 4',
				class: 'ck-heading_heading4'
			},
			{
				model: 'heading5',
				view: 'h5',
				title: 'Heading 5',
				class: 'ck-heading_heading5'
			},
			{
				model: 'heading6',
				view: 'h6',
				title: 'Heading 6',
				class: 'ck-heading_heading6'
			}
		]
	},
	image: {
		toolbar: [
			'toggleImageCaption',
			'imageTextAlternative',
			'|',
			'imageStyle:inline',
			'imageStyle:wrapText',
			'imageStyle:breakText',
			'|',
			'resizeImage'
		]
	},
	licenseKey: LICENSE_KEY,
	link: {
		addTargetToExternalLinks: true,
		defaultProtocol: 'https://',
		decorators: {
			toggleDownloadable: {
				mode: 'manual',
				label: 'Downloadable',
				attributes: {
					download: 'file'
				}
			}
		}
	},
	list: {
		properties: {
			styles: true,
			startIndex: true,
			reversed: true
		}
	},
	placeholder: 'Type or paste your content here!',
	// table: {
	// 	contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells', 'tableProperties', 'tableCellProperties']
	// }

};


// Initialize every editor once; keep the native textarea usable if enhancement fails.
async function initializeEditors() {
    for (const element of document.querySelectorAll('textarea[data-rmarchiv-editor]')) {
        if (element.dataset.editorInitialized) continue;
        element.dataset.editorInitialized = 'pending';
        try {
            const editor = await ClassicEditor.create(element, {
                ...ckEditorConfig,
                simpleUpload: {
                    uploadUrl: element.dataset.uploadUrl,
                    withCredentials: true,
                    headers: { 'X-CSRF-TOKEN': element.dataset.csrfToken }
                }
            });
            window.rmarchivEditors = window.rmarchivEditors || {};
            if (element.id) window.rmarchivEditors[element.id] = editor;
            element.dataset.editorInitialized = 'ready';
            editor.model.document.on('change:data', () => editor.updateSourceElement());
        } catch (error) {
            element.style.display = '';
            element.removeAttribute('hidden');
            element.dataset.editorInitialized = 'failed';
            console.error('RMArchiv editor initialization failed', error);
        }
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeEditors, { once: true });
} else {
    initializeEditors();
}
