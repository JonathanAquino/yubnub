const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const template = fs.readFileSync('app/views/command/new.mustache', 'utf8');
const code = template.match(/<script>\s*([\s\S]*?)<\/script>/)[1];
const nodes = {};
function node() {
    return {
        value: '', textContent: '', children: [],
        appendChild(child) { this.children.push(child); },
        set innerHTML(value) { throw new Error('HTML injection sink: ' + value); }
    };
}
let callback;
const document = {
    getElementById(id) { return nodes[id] ||= node(); },
    createElement() { return node(); },
    createTextNode(text) { return { textContent: text }; },
    add_command_form: { submit_button: { disabled: false } }
};
const context = vm.createContext({ document,
    window: { setTimeout(fn) { callback = fn; } },
    Ajax: { Request: function (url, options) { options.onComplete({ responseText: '{"exists":true}' }); } }
});
vm.runInContext(code, context);
const payload = '<img/src=x/onerror=alert(1)>';
document.getElementById('command_name').value = payload;
document.getElementById('test_command_text_box').value = '';
context.commandNameChanged(true);
assert.equal(nodes.test_command_label.textContent, payload);
callback();
assert.equal(document.add_command_form.submit_button.disabled, true);
assert.equal(nodes.error_message.children[0].href,
    '/parser/parse?command=' + encodeURIComponent('man ' + payload));
nodes.command_name.value = '<svg onload=alert(1)>';
context.commandNameChanged(true);
assert.equal(document.add_command_form.submit_button.disabled, true);
assert.ok(nodes.error_message.textContent.includes('<svg'));
console.log('PASS: command names remain text in labels, validation errors and duplicate links');
