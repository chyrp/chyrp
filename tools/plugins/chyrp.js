// Chyrp's own jQuery plugins and helpers (plus the long-adopted autogrow plugin).
// tools/build.js appends this file, unminified, to includes/lib/plugins.js.


/**
 * Auto Expanding Text Area (1.2.2)
 * by Chrys Bader (www.chrysbader.com), modified by Alex Suraci
 * chrysb@gmail.com
 *
 * Special thanks to:
 * Jake Chapa - jake@hybridstudio.com
 * John Resig - jeresig@gmail.com
 *
 * Copyright (c) 2008 Chrys Bader (www.chrysbader.com)
 * Dual licensed under the MIT (MIT-LICENSE.txt)
 * and GPL (GPL-LICENSE.txt) licenses.
 *
 *
 * NOTE: This script requires jQuery to work.  Download jQuery at www.jquery.com
 *
 */
(function(jQuery) {
  var self = null;
  jQuery.fn.autogrow = function(o) {
    return this.each(function() {
      new jQuery.autogrow(this, o);
    });
  };
  jQuery.autogrow = function(e, o) {
    if (o == "disable")
      return $(".autogrow-dummy").addClass("disabled")

    this.options = o || {};
    this.dummy = null;
    this.interval = null;
    this.line_height = this.options.lineHeight || parseInt(jQuery(e).css('line-height'));
    this.min_height = this.options.minHeight || parseInt(jQuery(e).css('min-height'));
    this.max_height = this.options.maxHeight || parseInt(jQuery(e).css('max-height'));;
    this.textarea = jQuery(e);
    if (this.line_height == NaN) this.line_height = 0;
    this.init();
  };
  jQuery.autogrow.fn = jQuery.autogrow.prototype = {
    autogrow: '1.2.2'
  };
  jQuery.autogrow.fn.extend = jQuery.autogrow.extend = jQuery.extend;
  jQuery.autogrow.fn.extend({
    init: function() {
      var self = this;
      this.textarea.css({
        overflow: 'hidden',
        display: 'block'
      });
      this.textarea.bind('focus', function() { self.startExpand() }).bind('blur', function() { self.stopExpand() });
      this.checkExpand();
    },
    startExpand: function() {
      var self = this;
      this.interval = window.setInterval(function() { self.checkExpand() }, 400);
      // this.textarea.keydown(function() {
      //     self.checkExpand()
      // })
    },
    stopExpand: function() {
      clearInterval(this.interval);
    },
    checkExpand: function() {
      if (this.dummy == null) {
        this.dummy = jQuery('<div />');
        this.dummy.css({
          fontSize: this.textarea.css('font-size'),
          fontFamily: this.textarea.css('font-family'),
          width: this.textarea.css('width'),
          padding: this.textarea.css('padding'),
          lineHeight: this.line_height + 'px',
          overflowX: 'hidden',
          display: "none"
        }).addClass("autogrow-dummy").appendTo('body');
      }

      if (this.dummy.hasClass("disabled"))
          return clearInterval(this.interval)

      var html = this.textarea.val().replace(/(<|>|&)/g, '&#160;');
      html = html.replace(/\n/g, '<br>new');

      var fixed = html.replace(/&#160;/g, '&nbsp;');

      if (this.dummy.html() != fixed) {
        this.dummy.html(html);
        if (this.max_height > 0 && (this.dummy.height() + this.line_height > this.max_height)) {
          this.textarea.css('overflow-y', 'auto');
        } else {
          this.textarea.css('overflow-y', 'hidden');
        if (this.textarea.height() < this.dummy.height() + this.line_height || (this.dummy.height() < this.textarea.height()))
          this.textarea.height(this.dummy.height() + this.line_height)
        }
      }
    }
  });
})(jQuery);

// I didn't write most of this. Unfortunately I can't find the original author.
// I've updated it to work with jQuery 1.3.
// If anyone knows the original author I'll gladly add attribution.
$.fn.tree = function(options){
  var self = this;

  $(this).sortable({
    items: options.sortOn,
    placeholder: "sort-placeholder",
    sortable: null,
    start: function(e, ui){
      $(this).sortable("instance").placeholder.hide();
      $(this).sortable("instance").refreshPositions(true);
      $(ui.item).addClass("sort-dragging")
    },
    stop: function(e, ui){
      options.done();
      $(ui.item).removeClass("sort-dragging");
    },
    sortIndicator: function(e, item, append, hardRefresh){
      if (append)
        append[0].appendChild(this.placeholder[0]);
      else
        item.item[0].parentNode.insertBefore(this.placeholder[0], (this.direction == 'down' ? item.item[0] : item.item[0].nextSibling));
    }
  });

  $(options.dropOn, $(this)).droppable({
    accept: options.sortOn,
    hoverClass: options.hoverClass,
    drop: function(e,ui){
      if ($(this).parent().hasClass("sort-dragging"))
        return;

      if (!$(this).parent().find("ul").length)
        $(this).parent().append(document.createElement("ul"));

      $(this).parent().find("ul:first").append(ui.draggable);
      $(self).sortable("instance")._noFinalSort = true;
    }
  });
};

// SVG fallback to PNG
$.fn.fixsvg = function(){
	$(this).each(function() {
		var filename = $(this).attr('src');
		if ( filename.indexOf(".svg") > -1 ) {
			var fallback = filename.replace("svg","png");
			$(this).on("error", function() {
	    		$(this).off('error'); this.src = fallback;
			})
    	}
	})
}

// Our custom field expander
$.fn.expand = function(){
  $(this).each(function(){
    if ($(this).parent().parent().hasClass("more_options"))
        return

    var id = $(this).attr("id")
    var dummy = ".dummy_"+ id

    $(document.createElement("span")).prependTo("body").addClass("dummy_"+ id).css({
      fontSize: $(this).css("font-size"),
      fontFamily: $(this).css("font-family"),
      padding: $(this).css("padding"),
      position: "absolute",
      top: -9999
    }).text($(this).val())

    $(this).keypress(function(e){
      $(dummy).text($(this).val() + String.fromCharCode(e.which))

      if (e.which == 8)
        $(dummy).text($(this).val().substring(0, $(this).val().length - 1))

      if ( $(dummy).width() > $(this).width() ) $(this).outerWidth("100%")

    })
  })
}

// "Loading..." overlay.
$.fn.loader = function(remove) {
	if ( $(this).hasClass("suppress_loader") ) {

	  if (remove) {
		$(this).removeClass("ajax_loading");
	    return this
	  }
	  $(this).addClass("ajax_loading");
	  return this

	} else {

	  if (remove) {
	    $(this).next().remove()
	    return this
	  }

	  var offset = $(this).offset()
	  var loading_top = ($(this).outerHeight() / 2) - 11
	  var loading_left = ($(this).outerWidth() / 2) - 63

	  $(this).after("<div class=\"load_overlay\"><img src=\""+site_url+"/includes/loading.gif\" style=\"display: none\" class=\"loading\" /></div>")

	  $(".load_overlay .loading").css({
	    position: "absolute",
	    top: loading_top+"px",
	    left: loading_left+"px",
	    display: "inline"
	  })

	  $(".load_overlay").css({
	    position: "absolute",
	    top: offset.top,
	    left: offset.left,
	    zIndex: 100,
	    width: $(this).outerWidth(),
	    height: $(this).outerHeight(),
	    background: "transparent url('"+site_url+"/includes/trans.png')",
	    textAlign: "center",
	  }).click(function(){ $(this).remove() })

	  return this
	}
}

// Originally from http://livepipe.net/extra/cookie
var Cookie = {
  set: function (name, value, days) {
    if (days) {
      var d = new Date();
      d.setTime(d.getTime() + (days * 1000 * 60 * 60 * 24));
      var expiry = "; expires=" + d.toGMTString();
    } else
      var expiry = "";

    document.cookie = name + "=" + value + expiry + "; path=/";
  },
  get: function(name){
    var nameEQ = name + "=";
    var ca = document.cookie.split(';');
    for (var i = 0; i < ca.length; i++) {
      var c = ca[i];

      while(c.charAt(0) == " ")
        c = c.substring(1,c.length);

      if(c.indexOf(nameEQ) == 0)
        return c.substring(nameEQ.length,c.length);
    }
    return null;
  },
  destroy: function(name){
    Cookie.set(name, "", -1);
  }
}

// The page's values from Theme::script_data, or from a script that set ChyrpData.
var Chyrp = window.Chyrp || {}
Chyrp.data = window.ChyrpData || (function() {
  var block = document.getElementById("chyrp-data")

  try {
    return JSON.parse(block ? block.textContent : "{}") || {}
  } catch (e) {
    return {}
  }
})()

// Used to check if AJAX responses are errors.
function isError(text) {
  return /HEY_JAVASCRIPT_THIS_IS_AN_ERROR_JUST_SO_YOU_KNOW$/m.test(text);
}

Array.prototype.indicesOf = function(value) {
  var results = []

  for (var j = 0; j < this.length; j++)
    if (typeof value != "string") {
      if (value.test(this[j]))
        results.push(j)
    } else if (this[j] == value)
      results.push(j)

  return results
}

Array.prototype.matching = function(match) {
  var matches = []

  for (var f = 0; f < this.length; f++)
    if (match.test(this[f]))
      matches.push(this[f])

  return matches
}

Array.prototype.remove = function(value) {
  if (value instanceof Array) {
    for (var r = 0; r < value.length; r++)
      this.remove(value[r])

    return
  }

  var indices = this.indicesOf(value)

  if (indices.length == 0)
    return

  for (var h = 0; h < indices.length; h++)
    this.splice(indices[h] - h, 1)

  return this
}
$(document).ready(function() {
  $('.post:not(.chat) .subpost').not(':has(h2.title)').addClass('no_title');
});

