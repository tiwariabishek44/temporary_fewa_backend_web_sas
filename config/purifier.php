<?php

/**
 * HTMLPurifier configuration.
 *
 * The 'default' profile mirrors the package vendor default and is used by the
 * bare clean()/Purifier::clean() calls across the app.
 *
 * The 'richtext' profile is a scoped, conservative widening of the allowed tag
 * set for long-form CMS content (e.g. compliance documents) where editors
 * legitimately need headings, lists, blockquotes and basic inline formatting.
 * It only adds safe formatting tags — no script/style/iframe/embed/event
 * attributes are permitted.
 *
 * @link http://htmlpurifier.org/live/configdoc/plain.html
 */

return [
    'encoding' => 'UTF-8',
    'finalize' => true,
    'ignoreNonStrings' => false,
    'cachePath' => storage_path('app/purifier'),
    'cacheFileMode' => 0755,
    'settings' => [
        'default' => [
            'HTML.Doctype' => 'HTML 4.01 Transitional',
            'HTML.Allowed' => 'div,b,strong,i,em,u,a[href|title],ul,ol,li,p[style],br,span[style],img[width|height|alt|src]',
            'CSS.AllowedProperties' => 'font,font-size,font-weight,font-style,font-family,text-decoration,padding-left,color,background-color,text-align',
            'AutoFormat.AutoParagraph' => true,
            'AutoFormat.RemoveEmpty' => true,
        ],

        // Scoped profile for long-form rich-text CMS bodies (compliance docs).
        // Adds headings, blockquote, pre/code, tables and horizontal rules to
        // the safe formatting set. No script/style/iframe/embed/on* allowed.
        'richtext' => [
            'HTML.Doctype' => 'HTML 4.01 Transitional',
            'HTML.Allowed' => 'h1,h2,h3,h4,h5,h6,p[style],div,br,hr,'
                .'b,strong,i,em,u,s,sub,sup,mark,small,span[style],'
                .'ul,ol,li,blockquote,pre,code,'
                .'a[href|title|target|rel],img[width|height|alt|src],'
                .'table,thead,tbody,tr,th,td',
            'CSS.AllowedProperties' => 'font,font-size,font-weight,font-style,font-family,text-decoration,padding-left,color,background-color,text-align',
            'AutoFormat.AutoParagraph' => true,
            'AutoFormat.RemoveEmpty' => true,
            'Attr.AllowedFrameTargets' => ['_blank'],
        ],

        // Strict profile for INBOUND email HTML rendered in the admin mailbox.
        // Inbound IMAP messages are fully attacker-controlled — anyone can email
        // the connected inbox — so this whitelists ONLY safe presentational
        // tags/attributes. HTMLPurifier removes everything not listed here, so
        // <script>, all on* event handlers, <iframe>/<object>/<embed> and any
        // javascript:/data: script URLs are stripped. URI.AllowedSchemes is
        // further narrowed to http/https/mailto/tel (no data:, no javascript:).
        // The sanitized result is ALSO rendered inside a sandboxed <iframe
        // srcdoc> (no allow-scripts) in the Blade view for defense in depth.
        'email' => [
            'HTML.Doctype' => 'HTML 4.01 Transitional',
            'HTML.Allowed' => 'h1,h2,h3,h4,h5,h6,p[style],div[style],br,hr,'
                .'b,strong,i,em,u,s,strike,sub,sup,mark,small,span[style],'
                .'font[color|face|size],'
                .'ul,ol,li,dl,dt,dd,blockquote,pre,code,'
                .'a[href|title|target|rel],img[src|alt|title|width|height|style],'
                .'table[style|width|border|cellpadding|cellspacing|align],'
                .'thead,tbody,tfoot,caption,center,'
                .'tr[style|align|valign],'
                .'th[style|colspan|rowspan|align|valign|width|height],'
                .'td[style|colspan|rowspan|align|valign|width|height]',
            'CSS.AllowedProperties' => 'color,background-color,background,font,'
                .'font-size,font-weight,font-style,font-family,text-decoration,'
                .'text-align,vertical-align,width,height,max-width,min-width,'
                .'padding,padding-left,padding-right,padding-top,padding-bottom,'
                .'margin,margin-left,margin-right,margin-top,margin-bottom,'
                .'border,border-top,border-bottom,border-left,border-right,'
                .'border-color,border-width,border-style,line-height',
            'URI.AllowedSchemes' => [
                'http' => true,
                'https' => true,
                'mailto' => true,
                'tel' => true,
            ],
            'Attr.AllowedFrameTargets' => ['_blank'],
            'AutoFormat.RemoveEmpty' => true,
        ],

        'test' => [
            'Attr.EnableID' => 'true',
        ],

        'youtube' => [
            'HTML.SafeIframe' => 'true',
            'URI.SafeIframeRegexp' => '%^(http://|https://|//)(www.youtube.com/embed/|player.vimeo.com/video/)%',
        ],

        'custom_definition' => [
            'id' => 'html5-definitions',
            'rev' => 1,
            'debug' => false,
            'elements' => [
                // http://developers.whatwg.org/sections.html
                ['section', 'Block', 'Flow', 'Common'],
                ['nav', 'Block', 'Flow', 'Common'],
                ['article', 'Block', 'Flow', 'Common'],
                ['aside', 'Block', 'Flow', 'Common'],
                ['header', 'Block', 'Flow', 'Common'],
                ['footer', 'Block', 'Flow', 'Common'],

                // Content model actually excludes several tags, not modelled here
                ['address', 'Block', 'Flow', 'Common'],
                ['hgroup', 'Block', 'Required: h1 | h2 | h3 | h4 | h5 | h6', 'Common'],

                // http://developers.whatwg.org/grouping-content.html
                ['figure', 'Block', 'Optional: (figcaption, Flow) | (Flow, figcaption) | Flow', 'Common'],
                ['figcaption', 'Inline', 'Flow', 'Common'],

                // http://developers.whatwg.org/the-video-element.html#the-video-element
                ['video', 'Block', 'Optional: (source, Flow) | (Flow, source) | Flow', 'Common', [
                    'src' => 'URI',
                    'type' => 'Text',
                    'width' => 'Length',
                    'height' => 'Length',
                    'poster' => 'URI',
                    'preload' => 'Enum#auto,metadata,none',
                    'controls' => 'Bool',
                ]],
                ['source', 'Block', 'Flow', 'Common', [
                    'src' => 'URI',
                    'type' => 'Text',
                ]],

                // http://developers.whatwg.org/text-level-semantics.html
                ['s', 'Inline', 'Inline', 'Common'],
                ['var', 'Inline', 'Inline', 'Common'],
                ['sub', 'Inline', 'Inline', 'Common'],
                ['sup', 'Inline', 'Inline', 'Common'],
                ['mark', 'Inline', 'Inline', 'Common'],
                ['wbr', 'Inline', 'Empty', 'Core'],

                // http://developers.whatwg.org/edits.html
                ['ins', 'Block', 'Flow', 'Common', ['cite' => 'URI', 'datetime' => 'CDATA']],
                ['del', 'Block', 'Flow', 'Common', ['cite' => 'URI', 'datetime' => 'CDATA']],
            ],
            'attributes' => [
                ['iframe', 'allowfullscreen', 'Bool'],
                ['table', 'height', 'Text'],
                ['td', 'border', 'Text'],
                ['th', 'border', 'Text'],
                ['tr', 'width', 'Text'],
                ['tr', 'height', 'Text'],
                ['tr', 'border', 'Text'],
            ],
        ],
        'custom_attributes' => [
            ['a', 'target', 'Enum#_blank,_self,_target,_top'],
        ],
        'custom_elements' => [
            ['u', 'Inline', 'Inline', 'Common'],
        ],
    ],
];
