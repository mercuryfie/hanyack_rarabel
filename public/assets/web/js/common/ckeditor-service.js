class MyUploadAdapter {
    constructor(loader) {
        this.loader = loader;
    }

    upload() {
        return this.loader.file
            .then(file => new Promise((resolve, reject) => {
                this._initRequest();
                this._initListeners(resolve, reject, file);
                this._sendRequest(file);
            }));
    }

    abort() {
        if (this.xhr) {
            this.xhr.abort();
        }
    }

    _initRequest() {
        const xhr = this.xhr = new XMLHttpRequest();
        xhr.open('POST', '/Api/Upload_file_editor', true);
        xhr.responseType = 'json';
    }

    _initListeners(resolve, reject, file) {
        const xhr = this.xhr;
        const loader = this.loader;
        const genericErrorText = `Couldn't upload file: ${file.name}.`;

        xhr.addEventListener('error', () => reject(genericErrorText));
        xhr.addEventListener('abort', () => reject());
        xhr.addEventListener('load', () => {
            const response = xhr.response;
            if (!response || response.error) {
                return reject(response && response.error ? response.error.message : genericErrorText);
            }
            resolve({
                default: response.url
            });
        });

        if (xhr.upload) {
            xhr.upload.addEventListener('progress', evt => {
                if (evt.lengthComputable) {
                    loader.uploadTotal = evt.total;
                    loader.uploaded = evt.loaded;
                }
            });
        }
    }

    _sendRequest(file) {
        const data = new FormData();
        data.append('upload', file);
        this.xhr.send(data);
    }
}

const EditorService = {
    instance: null,

    // 에디터 생성
    init: async function(selector = "#ckeditor") {
        const target = document.querySelector(selector);
        if (!target) return null;

        try {
            const editor = await ClassicEditor.create(target, {
                removePlugins: ['ImageCaption'],
                image: {
                    toolbar: ['imageStyle:full', 'imageStyle:side'],
                    upload: {
                        types: ['jpeg', 'png', 'gif']
                    }
                },
                toolbar: {
                    label: 'Basic styles',
                    icon: 'text',
                    initialData: '<p></p>',
                    items: [
                        "selectAll", "undo", "redo", "bold", "italic", "blockQuote",
                        "|", "numberedList", "bulletedList", "uploadImage",
                        "|", "link", "imageStyle:full", "imageStyle:side",
                        "indent", "outdent", "mediaEmbed"
                    ]
                },
                ckfinder: {
                    uploadUrl: '/Api/Upload_file_editor'
                },
                codeBlock: {
                    languages: [
                        { language: 'javascript', label: 'JavaScript' },
                        { language: 'html', label: 'HTML' }
                    ]
                },
                language: 'ko'
            });

            // 업로드 어댑터 바인딩
            editor.plugins.get('FileRepository').createUploadAdapter = (loader) => {
                return new MyUploadAdapter(loader);
            };

            this.instance = editor;
            return editor;
        } catch (error) {
            console.error('CKEditor 초기화 실패:', error);
            throw error;
        }
    },

    // 데이터 가져오기
    getData: function() {
        return this.instance ? this.instance.getData() : '';
    },

    // 데이터 주입하기
    setData: function(content) {
        if (this.instance) {
            this.instance.setData(content || '');
        }
    }
};