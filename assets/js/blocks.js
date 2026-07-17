( function () {
	'use strict';

	const registry = window.wc && window.wc.wcBlocksRegistry;
	const settingsApi = window.wc && window.wc.wcSettings;
	const element = window.wp && window.wp.element;
	const htmlEntities = window.wp && window.wp.htmlEntities;

	if ( ! registry || ! element ) {
		return;
	}

	const settings =
		( settingsApi && settingsApi.getSetting
			? settingsApi.getSetting( 'cryptonly_data', {} )
			: {} ) || {};

	const decode =
		htmlEntities && htmlEntities.decodeEntities
			? htmlEntities.decodeEntities
			: function ( value ) {
					return value;
			  };

	const defaultTitle =
		( window.wp && window.wp.i18n && window.wp.i18n.__ )
			? window.wp.i18n.__( 'Pay with Cryptonly', 'cryptonly-crypto-payment-gateway-for-woocommerce' )
			: 'Pay with Cryptonly';

	const title = decode( settings.title || defaultTitle );
	const description = decode( settings.description || '' );
	const icon = settings.icon || '';

	const Content = function () {
		return description ? element.createElement( 'div', null, description ) : null;
	};

	const Label = function ( props ) {
		const components = props ? props.components : null;
		const children = [];

		if ( icon ) {
			children.push(
				element.createElement( 'img', {
					src: icon,
					alt: '',
					className: 'cryptonly-payment-icon',
				} )
			);
		}

		if ( components && components.PaymentMethodLabel ) {
			children.push(
				element.createElement( components.PaymentMethodLabel, { text: title } )
			);
		} else {
			children.push( element.createElement( 'span', null, title ) );
		}

		return element.createElement(
			'span',
			{ className: 'cryptonly-payment-method-label' },
			children
		);
	};

	const cryptonlyPaymentMethod = {
		name: 'cryptonly',
		label: element.createElement( Label, null ),
		content: element.createElement( Content, null ),
		edit: element.createElement( Content, null ),
		canMakePayment: function () {
			if ( Object.prototype.hasOwnProperty.call( settings, 'currencySupported' ) && false === settings.currencySupported ) {
				return false;
			}

			return true;
		},
		ariaLabel: title,
		supports: {
			features: ( settings.supports && settings.supports.length )
				? settings.supports
				: [ 'products' ],
		},
	};

	registry.registerPaymentMethod( cryptonlyPaymentMethod );
} )();
