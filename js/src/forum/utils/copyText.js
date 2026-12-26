function copySelected(text) {
  const area = document.createElement('textarea');

  area.value = text;
  area.readOnly = true;
  area.style.cssText = 'position:fixed;top:-1000px;opacity:0';
  document.body.append(area);
  area.select();

  try {
    return document.execCommand('copy');
  } catch {
    return false;
  } finally {
    area.remove();
  }
}

/**
 * @param {string|Promise<string>} text
 * @returns {Promise<boolean>} false when the browser refused, rejected when the text did not come
 */
async function copyText(text) {
  const coming = Promise.resolve(text);

  if (navigator.clipboard?.write && window.ClipboardItem) {
    try {
      await navigator.clipboard.write([new ClipboardItem({ 'text/plain': coming.then((value) => new Blob([value], { type: 'text/plain' })) })]);

      return true;
    } catch {}
  }

  const value = await coming;

  try {
    await navigator.clipboard.writeText(value);

    return true;
  } catch {
    return copySelected(value);
  }
}

export default copyText;
