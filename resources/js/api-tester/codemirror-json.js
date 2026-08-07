import { EditorView, basicSetup } from 'codemirror';
import { json, jsonParseLinter } from '@codemirror/lang-json';
import { linter } from '@codemirror/lint';
import { oneDark } from '@codemirror/theme-one-dark';

window.mountJsonEditor = function (container, initialValue, onChange) {
    const view = new EditorView({
        doc: initialValue || '',
        extensions: [
            basicSetup,
            json(),
            linter(jsonParseLinter()),
            oneDark,
            EditorView.updateListener.of((u) => {
                if (u.docChanged) {
                    onChange(u.state.doc.toString());
                }
            }),
        ],
        parent: container,
    });
    return view;
};
