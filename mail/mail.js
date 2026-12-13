// Grow the message frame to fit its content (the frame itself runs no scripts).
(function () {
  var frame = document.querySelector('.mail-frame');
  if (!frame) return;
  function fit() {
    try {
      var doc = frame.contentDocument;
      if (!doc || !doc.body) return;
      var h = Math.max(doc.documentElement.scrollHeight, doc.body.scrollHeight);
      frame.style.height = Math.max(160, h + 4) + 'px';
    } catch (e) { /* keep the CSS height */ }
  }
  frame.addEventListener('load', function () {
    fit();
    // Images load after the document; re-measure as they arrive.
    var imgs = frame.contentDocument ? frame.contentDocument.images : [];
    for (var i = 0; i < imgs.length; i++) imgs[i].addEventListener('load', fit);
    setTimeout(fit, 800);
  });
  window.addEventListener('resize', fit);
})();
