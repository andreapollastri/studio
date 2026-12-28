/** Colours for the code of a chat: loaded the first time some is on screen. The languages a web project is made of. */
import hljs from 'highlight.js/lib/core';
import bash from 'highlight.js/lib/languages/bash';
import css from 'highlight.js/lib/languages/css';
import diff from 'highlight.js/lib/languages/diff';
import dockerfile from 'highlight.js/lib/languages/dockerfile';
import go from 'highlight.js/lib/languages/go';
import ini from 'highlight.js/lib/languages/ini';
import java from 'highlight.js/lib/languages/java';
import javascript from 'highlight.js/lib/languages/javascript';
import json from 'highlight.js/lib/languages/json';
import markdown from 'highlight.js/lib/languages/markdown';
import nginx from 'highlight.js/lib/languages/nginx';
import php from 'highlight.js/lib/languages/php';
import python from 'highlight.js/lib/languages/python';
import ruby from 'highlight.js/lib/languages/ruby';
import rust from 'highlight.js/lib/languages/rust';
import scss from 'highlight.js/lib/languages/scss';
import sql from 'highlight.js/lib/languages/sql';
import typescript from 'highlight.js/lib/languages/typescript';
import xml from 'highlight.js/lib/languages/xml';
import yaml from 'highlight.js/lib/languages/yaml';

const languages = { bash, css, diff, dockerfile, go, ini, java, javascript, json, markdown, nginx, php, python, ruby, rust, scss, sql, typescript, xml, yaml };
for (const [name, language] of Object.entries(languages)) hljs.registerLanguage(name, language);
hljs.registerAliases(['blade', 'vue', 'svelte'], { languageName: 'xml' });
hljs.registerAliases(['env', 'dotenv', 'conf'], { languageName: 'ini' });
hljs.registerAliases(['console', 'shell', 'terminal'], { languageName: 'bash' });

/** Past this a block stays plain: colouring it would hold the page. */
const MAX = 60_000;

export function highlight(code, language) {
    const text = code.textContent ?? '';
    if (text.length > MAX || !language || !hljs.getLanguage(language)) return;
    // hljs escapes the text and adds only its own spans
    code.innerHTML = hljs.highlight(text, { language, ignoreIllegals: true }).value;
}
