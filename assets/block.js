(function (blocks, element, i18n, blockEditor, components) {
  'use strict';

  var createElement = element.createElement;
  var InspectorControls = blockEditor.InspectorControls;
  var useBlockProps = blockEditor.useBlockProps;
  var PanelBody = components.PanelBody;
  var SelectControl = components.SelectControl;
  var TextControl = components.TextControl;
  var __ = i18n.__;

  blocks.registerBlockType('ask-first-analytics/privacy-choices', {
    apiVersion: 3,
    title: __('Analytics privacy choices', 'ask-first-analytics'),
    description: __('Adds a visitor control for reviewing optional analytics choices.', 'ask-first-analytics'),
    icon: 'privacy',
    category: 'widgets',
    attributes: {
      label: { type: 'string', default: __('Privacy choices', 'ask-first-analytics') },
      element: { type: 'string', default: 'button' }
    },
    supports: { html: false },
    edit: function (props) {
      var label = props.attributes.label || __('Privacy choices', 'ask-first-analytics');
      var blockProps = useBlockProps({ className: 'ask-first-analytics-block-preview' });

      return createElement(
        element.Fragment,
        null,
        createElement(
          InspectorControls,
          null,
          createElement(
            PanelBody,
            { title: __('Control settings', 'ask-first-analytics') },
            createElement(TextControl, {
              label: __('Label', 'ask-first-analytics'),
              value: label,
              onChange: function (value) { props.setAttributes({ label: value }); }
            }),
            createElement(SelectControl, {
              label: __('Display as', 'ask-first-analytics'),
              value: props.attributes.element,
              options: [
                { label: __('Button', 'ask-first-analytics'), value: 'button' },
                { label: __('Footer link', 'ask-first-analytics'), value: 'a' }
              ],
              onChange: function (value) { props.setAttributes({ element: value }); }
            })
          )
        ),
        createElement(
          'div',
          blockProps,
          createElement(
            props.attributes.element === 'a' ? 'span' : 'button',
            props.attributes.element === 'a'
              ? { className: 'ask-first-analytics-launcher' }
              : { className: 'ask-first-analytics-launcher', type: 'button', disabled: true },
            label
          )
        )
      );
    },
    save: function () { return null; }
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.blockEditor, window.wp.components);
