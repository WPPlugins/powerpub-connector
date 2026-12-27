(function (blocks, element, components, blockEditor, i18n) {
  "use strict";
  var h = element.createElement;
  blocks.registerBlockType("powerpub/ad-slot", {
    apiVersion: 3,
    title: i18n.__("PowerPub ad slot", "powerpub-connector"),
    icon: "megaphone",
    category: "widgets",
    attributes: { position: { type: "string", default: "sidebar" } },
    edit: function (props) {
      return h("div", blockEditor.useBlockProps(),
        h(components.SelectControl, {
          label: i18n.__("PowerPub placement", "powerpub-connector"),
          value: props.attributes.position,
          options: ["below_title", "after_intro", "between_sections", "before_conclusion", "below_hero", "above_resources", "sidebar", "before_footer"].map(function (p) { return { label: p, value: p }; }),
          onChange: function (p) { props.setAttributes({ position: p }); }
        }),
        h("p", null, i18n.__("Renders only on managed public posts after this position is enabled in PowerPub settings. No ads or tracking load in this editor.", "powerpub-connector"))
      );
    },
    save: function () { return null; }
  });
})(window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor, window.wp.i18n);
