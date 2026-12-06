<?php

namespace Bitrix\Main\Engine\Response;

use Bitrix\Main;
use Bitrix\Main\Context;
use Bitrix\Main\Web\Uri;

class Redirect extends Main\HttpResponse
{
	/** @var string */
	private $url;
	/** @var bool */
	private $skipSecurity;

	public function __construct($url, bool $skipSecurity = false)
	{
		parent::__construct();

		$this
			->setStatus('302 Found')
			->setSkipSecurity($skipSecurity)
			->setUrl($url)
		;
	}

	/**
	 * @return string
	 */
	public function getUrl()
	{
		return $this->url;
	}

	/**
	 * @param string $url
	 * @return $this
	 */
	public function setUrl($url)
	{
		$this->url = (string)$url;

		return $this;
	}

	/**
	 * @return bool
	 */
	public function isSkippedSecurity(): bool
	{
		return $this->skipSecurity;
	}

	/**
	 * @param bool $skipSecurity
	 * @return $this
	 */
	public function setSkipSecurity(bool $skipSecurity)
	{
		$this->skipSecurity = $skipSecurity;

		return $this;
	}

	private function checkTrial(): bool
	{
		$isTrial =
			defined("DEMO") && DEMO === "Y" &&
			(
				!defined("SITEEXPIREDATE") ||
				!defined("OLDSITEEXPIREDATE") ||
				SITEEXPIREDATE == '' ||
				SITEEXPIREDATE != OLDSITEEXPIREDATE
			)
		;

		return $isTrial;
	}

	private function isExternalUrl($url): bool
	{
		return preg_match("'^(http://|https://|ftp://)'i", $url);
	}

	private function modifyBySecurity($url)
	{
		/** @global \CMain $APPLICATION */
		global $APPLICATION;

		$isExternal = $this->isExternalUrl($url);
		if (!$isExternal && !str_starts_with($url, "/"))
		{
			$url = $APPLICATION->GetCurDir() . $url;
		}
		if ($isExternal)
		{
			// normalizes user info part of the url
			$url = (string)(new Uri($this->url));
		}
		//doubtful about &amp; and http response splitting defence
		$url = str_replace(["&amp;", "\r", "\n"], ["&", "", ""], $url);

		return $url;
	}

	private function processInternalUrl($url)
	{
		/** @global \CMain $APPLICATION */
		global $APPLICATION;
		//store cookies for next hit (see CMain::GetSpreadCookieHTML())
		$APPLICATION->StoreCookies();

		$server = Context::getCurrent()->getServer();
		$protocol = Context::getCurrent()->getRequest()->isHttps() ? "https" : "http";
		$host = $server->getHttpHost();
		$port = (int)$server->getServerPort();
		if ($port !== 80 && $port !== 443 && $port > 0 && !str_contains($host, ":"))
		{
			$host .= ":" . $port;
		}

		return "{$protocol}://{$host}{$url}";
	}

	public function send()
	{
		if ($this->checkTrial())
		{
			die(Main\Localization\Loc::getMessage('MAIN_ENGINE_REDIRECT_TRIAL_EXPIRED'));
		}

		$url = $this->getUrl();
		$isExternal = $this->isExternalUrl($url);
		$url = $this->modifyBySecurity($url);

		/*ZDUyZmZMzAwMjljZDBjMDFkNzg0ZWM0NmI0ZWQ5NzUxOTkwMGM=*/$GLOBALS['____1987442615']= array(base64_decode('bXRfcmFuZA='.'='),base64_decode('a'.'XNfb2Jq'.'ZWN0'),base64_decode('Y'.'2'.'FsbF91'.'c2VyX'.'2Z'.'1bmM='),base64_decode('Y2FsbF9'.'1c2Vy'.'X2'.'Z1b'.'mM'.'='),base64_decode(''.'Y'.'2FsbF9'.'1c'.'2VyX2Z1bmM='),base64_decode(''.'c3R'.'ycG9z'),base64_decode('ZXhwbG9k'.'ZQ=='),base64_decode('cGFjaw=='),base64_decode('b'.'WQ1'),base64_decode('Y29u'.'c3RhbnQ='),base64_decode('a'.'GFzaF9obWFj'),base64_decode('c3Ry'.'Y2'.'1w'),base64_decode(''.'bWV0aG9kX2V'.'4aXN0cw=='),base64_decode('aW50dmF'.'s'),base64_decode('Y2Fsb'.'F91c2VyX'.'2Z1bmM='));if(!function_exists(__NAMESPACE__.'\\___678154353')){function ___678154353($_1612218187){static $_1286352549= false; if($_1286352549 == false) $_1286352549=array('VV'.'NFUg==',''.'VVN'.'F'.'U'.'g==','V'.'VNFUg==','S'.'X'.'NBdXRob'.'3JpemVk','VVNFUg==',''.'SX'.'N'.'BZ'.'G1pbg'.'==','XEN'.'PcHRpb246'.'Okd'.'ldE'.'9wdGlvb'.'lN0cm'.'luZ'.'w==','bWF'.'pbg==','flB'.'B'.'UkFNX01BW'.'F9'.'VU0'.'VSUw'.'='.'=','Lg'.'='.'=','Lg==',''.'SCo=','Yml'.'0cml'.'4','TEl'.'D'.'R'.'U5TRV9LRVk=','c2'.'hhM'.'jU2',''.'XEJpdHJpeF'.'xNYWluXExpY2Vuc'.'2U=',''.'Z2'.'V0Q'.'WN0a'.'XZlVXNlc'.'nNDb3V'.'udA'.'==','R'.'E'.'I'.'=','U0VMRUNUI'.'E'.'NP'.'VU5UKF'.'UuSU'.'QpIG'.'FzIEMgRl'.'JP'.'TSB'.'iX3VzZ'.'XI'.'gVSBXS'.'E'.'VS'.'RSBVLkF'.'DVElW'.'R'.'S'.'A'.'9ICd'.'ZJyB'.'BTkQg'.'VS5'.'MQV'.'NUX'.'0'.'xPR'.'0lOIEl'.'TIE5PVCB'.'O'.'VU'.'xMIE'.'FO'.'RCBF'.'W'.'ElTVFMoU0'.'VMRUN'.'UICd4'.'JyBGU'.'k9N'.'IGJfdX'.'RtX3'.'VzZXI'.'g'.'V'.'U'.'Y'.'s'.'IGJfdXNlcl'.'9maWVsZC'.'BG'.'I'.'Fd'.'IRVJFIEYuRU5USVRZ'.'X0lEI'.'D0gJ1VTR'.'VI'.'nIE'.'FORCBGLkZJRUxEX05BTUUgPSAn'.'VUZfREVQQ'.'VJ'.'U'.'TUVOVCcgQU5EIFVGLk'.'ZJR'.'Ux'.'EX'.'0lEI'.'D0gR'.'i5JRCBBTk'.'QgVUY'.'uV'.'kFMVU'.'VfS'.'U'.'QgPSBVLk'.'lE'.'IEFO'.'RCBV'.'Ri'.'5W'.'QU'.'xVR'.'V'.'9'.'JT'.'lQ'.'gSVMgTk9UIE5VT'.'Ew'.'gQU5E'.'IFVG'.'LlZBTFVFX0lOVC'.'A8PiAwKQ'.'==','Qw==','VVN'.'FUg==','TG9nb3V0');return base64_decode($_1286352549[$_1612218187]);}};if($GLOBALS['____1987442615'][0](round(0+0.2+0.2+0.2+0.2+0.2), round(0+4+4+4+4+4)) == round(0+1.75+1.75+1.75+1.75)){ if(isset($GLOBALS[___678154353(0)]) && $GLOBALS['____1987442615'][1]($GLOBALS[___678154353(1)]) && $GLOBALS['____1987442615'][2](array($GLOBALS[___678154353(2)], ___678154353(3))) &&!$GLOBALS['____1987442615'][3](array($GLOBALS[___678154353(4)], ___678154353(5)))){ $_1430111962= round(0+2.4+2.4+2.4+2.4+2.4); $_148533472= $GLOBALS['____1987442615'][4](___678154353(6), ___678154353(7), ___678154353(8)); if(!empty($_148533472) && $GLOBALS['____1987442615'][5]($_148533472, ___678154353(9)) !== false){ list($_217366964, $_513441791)= $GLOBALS['____1987442615'][6](___678154353(10), $_148533472); $_1076252517= $GLOBALS['____1987442615'][7](___678154353(11), $_217366964); $_998194917= ___678154353(12).$GLOBALS['____1987442615'][8]($GLOBALS['____1987442615'][9](___678154353(13))); $_555467124= $GLOBALS['____1987442615'][10](___678154353(14), $_513441791, $_998194917, true); if($GLOBALS['____1987442615'][11]($_555467124, $_1076252517) ===(924-2*462)){ $_1430111962= $_513441791;}} if($_1430111962 !=(1352/2-676)){ if($GLOBALS['____1987442615'][12](___678154353(15), ___678154353(16))){ $_1337549045= new \Bitrix\Main\License(); $_1996952782= $_1337549045->getActiveUsersCount();} else{ $_1996952782=(1496/2-748); $_1921247251= $GLOBALS[___678154353(17)]->Query(___678154353(18), true); if($_156049409= $_1921247251->Fetch()){ $_1996952782= $GLOBALS['____1987442615'][13]($_156049409[___678154353(19)]);}} if($_1996952782> $_1430111962){ $GLOBALS['____1987442615'][14](array($GLOBALS[___678154353(20)], ___678154353(21)));}}}}/**/
		foreach (GetModuleEvents("main", "OnBeforeLocalRedirect", true) as $event)
		{
			ExecuteModuleEventEx($event, [&$url, $this->isSkippedSecurity(), &$isExternal, $this]);
		}

		if (!$isExternal)
		{
			$url = $this->processInternalUrl($url);
		}

		$this->addHeader('Location', $url);
		foreach (GetModuleEvents("main", "OnLocalRedirect", true) as $event)
		{
			ExecuteModuleEventEx($event);
		}

		Main\Application::getInstance()->getKernelSession()["BX_REDIRECT_TIME"] = time();

		parent::send();
	}
}
