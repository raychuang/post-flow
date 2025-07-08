import apiFetch from '@wordpress/api-fetch';
import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';


const TEXTDOMAIN=window.postflowData.textdomain || 'post-flow';

const getSettings=(callback) =>{
	apiFetch( { path: '/wp/v2/settings' } ).then( ( data ) => {
		if (data.post_flow_settings) {
			callback(data.post_flow_settings);
		} else {
			callback({});
		}
	});
}
const useSaveSettings = () => {
    const { createSuccessNotice } = useDispatch(noticesStore);
    return (settings) => {
        apiFetch({
            path: '/wp/v2/settings',
            method: 'POST',
            data: {
                post_flow_settings: settings,
            },
        }).then(() => {
            createSuccessNotice(
                __('Settings saved.', 'post-flow'),
            );
        });
    };
};
export { getSettings, useSaveSettings, TEXTDOMAIN };
