import Dashboard from './components/Dashboard';
import Notices from './components/Notice'
import {  ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useState,useEffect } from '@wordpress/element';
import { getSettings,useSaveSettings,TEXTDOMAIN } from './utils/utils';

const App = () => {
	const [settings, setSettings] = useState(window.postflowData.default_settings || {});
	const saveSettings = useSaveSettings();
	const toggleEnable = () => {
		const { enable } = settings;
		const newSettings = { ...settings, enable: !enable };
		saveSettings(newSettings);
		setSettings(newSettings);
	}
	useEffect( () => {
		getSettings( (data) => {
			if (data) {
				console.log(data);
				setSettings(data);
			}
		});
    }, [] );


    return (
        <div>
			<Notices/>
			<div className="app-header">
				<h2 className='app-title'>Post Flow</h2>
				<ToggleControl
				label={ settings.enable ? __( 'Enabled',TEXTDOMAIN ): __( 'Disabled', TEXTDOMAIN ) }
				checked={ settings.enable }
				onChange={toggleEnable}
				/>
			</div>
            {settings.enable && <Dashboard />}
        </div>
     );
}

export default App;
