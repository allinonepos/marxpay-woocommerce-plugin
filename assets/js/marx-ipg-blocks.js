(function (blocksRegistry, settings, element, htmlEntities) {
    if (!blocksRegistry || !settings || !element) {
        return;
    }

    var createElement = element.createElement;
    var useEffect = element.useEffect;
    var useState = element.useState;
    var paymentSettings = settings.getPaymentMethodData('marx_ipg', {});
    var paymentMethods = paymentSettings.paymentMethods || [];
    var title = htmlEntities && htmlEntities.decodeEntities
        ? htmlEntities.decodeEntities(paymentSettings.title || 'Marx IPG')
        : (paymentSettings.title || 'Marx IPG');
    var logo = paymentSettings.logo || '';

    function PaymentContent(props) {
        var state = useState(paymentSettings.defaultPaymentMethod || 'OTHER');
        var selectedMethod = state[0];
        var setSelectedMethod = state[1];
        var onPaymentSetup = props.eventRegistration.onPaymentSetup || props.eventRegistration.onPaymentProcessing;

        useEffect(function () {
            if (!onPaymentSetup) {
                return undefined;
            }

            return onPaymentSetup(function () {
                return {
                    type: props.emitResponse.responseTypes.SUCCESS,
                    meta: {
                        paymentMethodData: {
                            marx_ipg_payment_method: selectedMethod
                        }
                    }
                };
            });
        }, [onPaymentSetup, props.emitResponse.responseTypes.SUCCESS, selectedMethod]);

        var methodFields = paymentSettings.showPaymentMethodSelection
            ? createElement(
                'fieldset',
                { className: 'marx-ipg-payment-methods marx-ipg-block-payment-methods' },
                createElement('legend', null, 'Payment Method'),
                paymentMethods.map(function (method) {
                    var inputId = 'marx-ipg-block-payment-method-' + method.value.toLowerCase().replace(/[^a-z0-9]+/g, '-');

                    return createElement(
                        'div',
                        { className: 'marx-ipg-payment-method', key: method.value },
                        createElement('input', {
                            type: 'radio',
                            id: inputId,
                            name: 'marx_ipg_payment_method',
                            value: method.value,
                            checked: selectedMethod === method.value,
                            onChange: function () {
                                setSelectedMethod(method.value);
                            }
                        }),
                        createElement(
                            'label',
                            { htmlFor: inputId },
                            method.image
                                ? createElement('img', { src: method.image, alt: method.label, className: 'marx-ipg-card-logo' })
                                : createElement('span', { className: 'marx-ipg-bank-text' }, method.label)
                        )
                    );
                })
            )
            : null;

        return createElement(
            'div',
            { className: 'marx-ipg-block-payment' },
            paymentSettings.description
                ? createElement('p', null, htmlEntities && htmlEntities.decodeEntities
                    ? htmlEntities.decodeEntities(paymentSettings.description.replace(/<[^>]*>/g, ''))
                    : paymentSettings.description)
                : null,
            methodFields
        );
    }

    blocksRegistry.registerPaymentMethod({
        name: 'marx_ipg',
        label: createElement(
            'span',
            { className: 'marx-ipg-block-label' },
            createElement('span', null, title),
            logo
                ? createElement('img', {
                    src: logo,
                    alt: 'Marx',
                    className: 'marx-ipg-block-logo'
                })
                : null
        ),
        content: createElement(PaymentContent),
        edit: createElement(PaymentContent),
        canMakePayment: function () {
            return true;
        },
        ariaLabel: title,
        supports: {
            features: paymentSettings.supports || ['products']
        }
    });
})(
    window.wc && window.wc.wcBlocksRegistry,
    window.wc && window.wc.wcSettings,
    window.wp && window.wp.element,
    window.wp && window.wp.htmlEntities
);
