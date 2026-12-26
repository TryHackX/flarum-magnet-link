const OPEN = '[magnet]';
const CLOSE = '[/magnet]';

export default function wrapInTags(editor) {
  const [start, end] = editor.getSelectionRange();

  editor.insertBetween(end, end, CLOSE, false);
  editor.insertBetween(start, start, OPEN, false);
  editor.moveCursorTo(end + OPEN.length + (start === end ? 0 : CLOSE.length));
}
