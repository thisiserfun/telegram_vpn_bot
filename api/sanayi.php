<?php

class Sanayi{
    
    private $base_url;
    private $session;
    private $headers;
    private $username;
    private $password;
    private $panel_code;
    
    public function __construct($base_url, $session, $username = null, $password = null, $panel_code = null) {
        $this->base_url = $base_url;
        $this->session = $session;
        $this->username = $username;
        $this->password = $password;
        $this->panel_code = $panel_code;
        $this->updateHeaders();
    }
    
    private function updateHeaders() {
        // تغییر مهم: استفاده از 3x-ui به جای session
        $this->headers = [
            "Cookie: 3x-ui=" . $this->session,
            "User-Agent: Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:103.0) Gecko/20100101 Firefox/103.0",
            "Connection: keep-alive",
            "Content-Type: application/x-www-form-urlencoded; charset=UTF-8",
            "Host: " . str_replace(['https://', 'http://'], ['', ''], $this->base_url),
            "Origin: " . $this->base_url,
            "Referer: " . $this->base_url . '/panel/inbounds',
            "X-Requested-With: XMLHttpRequest",
            "Accept: application/json, text/javascript, */*; q=0.01",
            "Accept-Language: en-US,en;q=0.9",
            "Accept-Encoding: gzip, deflate, br"
        ];
    }
    
    private function refreshSession() {
        $log_file = 'sanayi_debug.log';
        file_put_contents($log_file, "\n--- RefreshSession ---\n", FILE_APPEND);
        
        if($this->username && $this->password) {
            file_put_contents($log_file, "Username: " . $this->username . "\n", FILE_APPEND);
            file_put_contents($log_file, "URL: " . $this->base_url . "\n", FILE_APPEND);
            
            $response = loginPanelSanayi($this->base_url, $this->username, $this->password);
            
            file_put_contents($log_file, "Login Response: " . json_encode($response) . "\n", FILE_APPEND);
            
            if($response['success']) {
                if(file_exists('cookie.txt')) {
                    $cookie_content = file_get_contents('cookie.txt');
                    file_put_contents($log_file, "Cookie Content: " . $cookie_content . "\n", FILE_APPEND);
                    
                    // گرفتن session از کوکی 3x-ui
                    preg_match('/3x-ui\s+([^\s\n]+)/', $cookie_content, $matches);
                    
                    if(!isset($matches[1])) {
                        $lines = explode("\n", $cookie_content);
                        foreach($lines as $line) {
                            if(strpos($line, '#') === false && strpos($line, '3x-ui') !== false) {
                                $parts = preg_split('/\s+/', trim($line));
                                if(count($parts) >= 7) {
                                    $new_session = end($parts);
                                    file_put_contents($log_file, "Found session from line parsing: " . $new_session . "\n", FILE_APPEND);
                                    break;
                                }
                            }
                        }
                    } else {
                        $new_session = trim($matches[1]);
                        file_put_contents($log_file, "Found session from regex: " . $new_session . "\n", FILE_APPEND);
                    }
                    
                    if(isset($new_session) && !empty($new_session)) {
                        file_put_contents($log_file, "New Session: " . $new_session . "\n", FILE_APPEND);
                        
                        $this->session = $new_session;
                        $this->updateHeaders();
                        
                        if($this->panel_code) {
                            global $sql;
                            $sql->query("UPDATE `panels` SET `token` = '$new_session' WHERE `code` = '{$this->panel_code}'");
                        }
                        
                        if(file_exists('cookie.txt')) unlink('cookie.txt');
                        return true;
                    } else {
                        file_put_contents($log_file, "ERROR: Session not found in cookie\n", FILE_APPEND);
                    }
                } else {
                    file_put_contents($log_file, "ERROR: cookie.txt not found\n", FILE_APPEND);
                }
            } else {
                file_put_contents($log_file, "ERROR: Login failed: " . json_encode($response) . "\n", FILE_APPEND);
            }
        } else {
            file_put_contents($log_file, "ERROR: Username or password not set\n", FILE_APPEND);
        }
        return false;
    }
    
    private function makeRequest($url, $method = 'POST', $data = null, $retry = true) {
        $log_file = 'sanayi_debug.log';
        file_put_contents($log_file, "\n--- MakeRequest ---\n", FILE_APPEND);
        file_put_contents($log_file, "URL: " . $url . "\n", FILE_APPEND);
        file_put_contents($log_file, "Method: " . $method . "\n", FILE_APPEND);
        file_put_contents($log_file, "Retry: " . ($retry ? 'true' : 'false') . "\n", FILE_APPEND);
        file_put_contents($log_file, "Current Headers: " . json_encode($this->headers) . "\n", FILE_APPEND);
        
        $curl = curl_init();
        
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $this->headers,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSL_VERIFYPEER => false
        ];
        
        if($data) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $data;
        }
        
        curl_setopt_array($curl, $options);
        $response = curl_exec($curl);
        $http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($curl);
        curl_close($curl);
        
        file_put_contents($log_file, "HTTP Code: " . $http_code . "\n", FILE_APPEND);
        file_put_contents($log_file, "CURL Error: " . $curl_error . "\n", FILE_APPEND);
        file_put_contents($log_file, "Response Length: " . strlen($response) . "\n", FILE_APPEND);
        file_put_contents($log_file, "Response (first 500 chars): " . substr($response, 0, 500) . "\n", FILE_APPEND);
        
        // اگر خطای 401 یا 403 دریافت کردیم
        if(($http_code == 401 || $http_code == 403) && $retry) {
            file_put_contents($log_file, "Session expired, trying to refresh...\n", FILE_APPEND);
            if($this->refreshSession()) {
                file_put_contents($log_file, "Session refreshed successfully\n", FILE_APPEND);
                return $this->makeRequest($url, $method, $data, false);
            } else {
                file_put_contents($log_file, "Failed to refresh session\n", FILE_APPEND);
            }
        }
        
        return $response;
    }
    
    private function convertToBytes($from) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $number = substr($from, 0, -2);
        $suffix = strtoupper(substr($from,-2));
    
        if(is_numeric(substr($suffix, 0, 1))) {
            return preg_replace('/[^\d]/', '', $from);
        }
    
        $exponent = array_flip($units)[$suffix] ?? null;
        if($exponent === null) {
            return null;
        }
    
        return $number * (1024 ** $exponent);
    }
    
    private function getH($url) {
        $curl = curl_init();
        curl_setopt_array($curl, array(
          CURLOPT_URL => $url,
          CURLOPT_RETURNTRANSFER => true,
        ));
        $response = curl_exec($curl);
        curl_close($curl);
        return json_decode( $response , true );      
    }
    
    private function gen_uuid() {
        return sprintf( '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ),
            mt_rand( 0, 0xffff ),
            mt_rand( 0, 0x0fff ) | 0x4000,
            mt_rand( 0, 0x3fff ) | 0x8000,
            mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff )
        );
    }
    
    private function CreateI2D() {
      $id = substr(sha1(microtime() . rand(111111, 999999)), 0, 10);
      return $id;
    }
    
    private function request($url, $method = false, array $headers = null, $data = null) {
      $curl = curl_init();
  
      $options = [
          CURLOPT_URL => $url,
          CURLOPT_POST => $method,
          CURLOPT_POSTFIELDS => $data,
          CURLOPT_HEADER => false,
          CURLOPT_HTTPHEADER => $headers,
          CURLOPT_RETURNTRANSFER => true
      ];
  
      curl_setopt_array($curl, $options);
      $result = curl_exec($curl);
      curl_close($curl);
      return $result;
    }

    public function generateRandomString($length = 8) {
        $bytes = random_bytes($length);
        return bin2hex($bytes);
    }
    
    public function checkId($inbound_id) {
        $log_file = 'sanayi_debug.log';
        
        try {
            file_put_contents($log_file, "=== CheckID Debug Log ===\n", FILE_APPEND);
            file_put_contents($log_file, "Time: " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
            file_put_contents($log_file, "Inbound ID: " . $inbound_id . "\n", FILE_APPEND);
            file_put_contents($log_file, "Base URL: " . $this->base_url . "\n", FILE_APPEND);
            file_put_contents($log_file, "Session: " . $this->session . "\n", FILE_APPEND);
            
            $url = $this->base_url . '/panel/inbound/list';
            file_put_contents($log_file, "Request URL: " . $url . "\n", FILE_APPEND);
            file_put_contents($log_file, "Headers: " . json_encode($this->headers) . "\n", FILE_APPEND);
            
            $result = $this->makeRequest($url);
            
            file_put_contents($log_file, "Raw Response: " . substr($result, 0, 1000) . "\n", FILE_APPEND);
            
            if (!$result) {
                file_put_contents($log_file, "ERROR: No response from server\n", FILE_APPEND);
                return json_encode(['status' => false, 'error' => 'No response from server']);
            }
            
            $decoded = json_decode($result, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                file_put_contents($log_file, "JSON Decode Error: " . json_last_error_msg() . "\n", FILE_APPEND);
                return json_encode(['status' => false, 'error' => 'Response is not valid JSON']);
            }
            
            file_put_contents($log_file, "Decoded Response Keys: " . json_encode(array_keys($decoded)) . "\n", FILE_APPEND);
            
            // بررسی موفقیت
            if(isset($decoded['success']) && $decoded['success'] === false) {
                file_put_contents($log_file, "API returned error: " . $decoded['msg'] . "\n", FILE_APPEND);
                return json_encode(['status' => false, 'error' => $decoded['msg']]);
            }
            
            if (!isset($decoded['obj'])) {
                file_put_contents($log_file, "ERROR: 'obj' key not found in response\n", FILE_APPEND);
                file_put_contents($log_file, "Full decoded response: " . json_encode($decoded) . "\n", FILE_APPEND);
                return json_encode(['status' => false, 'error' => 'Invalid response format']);
            }
            
            $status = false;
            foreach ($decoded['obj'] as $value) {
                if ($value['id'] == $inbound_id) {
                    $status = true;
                    break;
                }
            }
            
            file_put_contents($log_file, "Check Result: " . ($status ? 'Found' : 'Not Found') . "\n", FILE_APPEND);
            file_put_contents($log_file, "=== End of Log ===\n\n", FILE_APPEND);
            
            return json_encode(['status' => $status]);
            
        } catch (Exception $e) {
            file_put_contents($log_file, "Exception: " . $e->getMessage() . "\n", FILE_APPEND);
            file_put_contents($log_file, "=== End of Log ===\n\n", FILE_APPEND);
            return json_encode(['status' => false, 'error' => $e->getMessage()]);
        }
    }
    
    public function Status(){
        $url = $this->base_url . '/server/status';
        $result = $this->makeRequest($url);
        return $result;
    }
    
    public function getSubPort() {
        $url = $this->base_url . '/panel/setting/all';
        $result = $this->makeRequest($url);
        return $result;
    }

    public function getPortById($id) {
        $url = $this->base_url . '/panel/inbound/list';
        $result = $this->makeRequest($url);
        $decoded = json_decode($result, true);
        
        if(isset($decoded['obj'])) {
            foreach ($decoded['obj'] as $value) {
                if ($value['id'] == $id) {
                    return json_encode(['status' => true, 'port' => $value['port'], 448]);
                }
            }
        }
        return json_encode(['status' => false, 'msg' => 'id is not found !', 'status_code' => 404]);
    }
    
    public function addClient($name, $id, $date, $limit){
        
        $url = $this->base_url . '/panel/inbound/addClient';
        
        $total = $this->convertToBytes($limit.'GB');
        $expiryTimePlus = $date * 86400;
        $date = intval((time() + $expiryTimePlus) * 1000);
        $randomKey = $this->gen_uuid();
        $subid = $this->generateRandomString();
        
        $subPortResult = json_decode($this->getSubPort(), true);
        $subPort = $subPortResult['obj']['subPort'] ?? 2096;
        
        $parts = parse_url($this->base_url);
        
        $settings = json_encode([
            "clients" => [[
                "id" => $randomKey,
                "flow" => "",
                "email" => $name,
                "limitIp" => 1,
                "totalGB" => $total,
                "expiryTime" => $date,
                "enable" => true,
                "tgId" => "",
                "subId" => $subid
            ]]
        ]);
        
        $data = "id=$id&settings=$settings";
        
        $resp = $this->makeRequest($url, 'POST', $data);
        $decoded = json_decode($resp, true);
        
        if(isset($decoded['success']) && $decoded['success'] == true){
            return json_encode(['status' => true, 'msg' => 'successful', 'results' => ['subscribe' => str_replace($parts['port'], $subPort, $this->base_url) . '/sub/' . $subid, 'id' => $randomKey, 'remark' => $name, 'limitIp' => 1, 'totalGB' => $total, 'expiryTime' => $date, 'subId' => $subid, 'subPort' => $subPort]], 448);
        } else {
            return json_encode(['status' => false, 'msg' => 'unsuccessful', 'results' => ['id' => $randomKey, 'remark' => $name, 'limitIp' => 1, 'totalGB' => $total, 'expiryTime' => $date, 'subId' => $subid]], 448);
        }
        
    }

    public function getUserInfo($name, $id) {
        $url = $this->base_url . '/panel/inbound/list';
        $result = $this->makeRequest($url);
        $decoded = json_decode($result, true);

        if(isset($decoded['obj'])) {
            foreach ($decoded['obj'] as $value) {
                if ($value['id'] == $id) {
                    $clients = $value['clientStats'] ?? [];
                    foreach ($clients as $client) {
                        if ($client['email'] == $name) {
                            return json_encode(['status' => true, 'result' => $client], 448);
                        }
                    }
                }
            }
        }
        return json_encode(['status' => false, 'msg' => 'not found', 'status_code' => 404], 448);
    }

    public function addExpire($remark, $date, $id) {
        $url = $this->base_url . '/panel/inbound/list';
        $result = $this->makeRequest($url);
        $decoded = json_decode($result, true);

        if(!isset($decoded['obj'])) {
            return json_encode(['status' => false, 'msg' => 'failed to get inbounds'], 448);
        }

        $inbound_key = 0;
        $client_key = 0;
        foreach ($decoded['obj'] as $i => $value) {
            if ($value['id'] == $id) {
                $inbound_key = $i;
                $clients = $value['clientStats'] ?? [];
                foreach ($clients as $client) {
                    if ($client['email'] == $remark) {
                        $client_key = $client['id'];
                    }
                }
            }
        }
        
        $client_uuids = json_decode($decoded['obj'][$inbound_key]['settings'], true)['clients'];
        $uuid = null;
        $expiryTime = null;
        $total = null;
        $subId = null;
        
        foreach ($client_uuids as $client_uuid) {
            if ($client_uuid['email'] == $remark) {
                $uuid = $client_uuid['id'];
                $expiryTime = $client_uuid['expiryTime'];
                $total = $client_uuid['totalGB'];
                $subId = $client_uuid['subId'];
            }
        }

        if(!$uuid) {
            return json_encode(['status' => false, 'msg' => 'client not found'], 448);
        }

        $update_url = $this->base_url . '/panel/inbound/updateClient/' . $uuid;

        $settings = json_encode([
            "clients" => [[
                "id" => $uuid,
                "flow" => "",
                "email" => $remark,
                "limitIp" => 1,
                "totalGB" => $total,
                "expiryTime" => $expiryTime + (86400 * 1000 * $date),
                "enable" => true,
                "tgId" => "",
                "subId" => $subId
            ]]
        ]);
        
        $data = "id=$id&settings=$settings";
        
        $resp = $this->makeRequest($update_url, 'POST', $data);
        $decoded_resp = json_decode($resp, true);
        
        if(isset($decoded_resp['success']) && $decoded_resp['success'] == true){
            return json_encode(['status' => true, 'msg' => 'successful'], 448);
        } else {
            return json_encode(['status' => false, 'msg' => 'unsuccessful'], 448);
        }
    }

    public function addVolume($remark, $limit, $id) {
        $url = $this->base_url . '/panel/inbound/list';
        $result = $this->makeRequest($url);
        $decoded = json_decode($result, true);

        if(!isset($decoded['obj'])) {
            return json_encode(['status' => false, 'msg' => 'failed to get inbounds'], 448);
        }

        $inbound_key = 0;
        $client_key = 0;
        foreach ($decoded['obj'] as $i => $value) {
            if ($value['id'] == $id) {
                $inbound_key = $i;
                $clients = $value['clientStats'] ?? [];
                foreach ($clients as $client) {
                    if ($client['email'] == $remark) {
                        $client_key = $client['id'];
                    }
                }
            }
        }
        
        $client_uuids = json_decode($decoded['obj'][$inbound_key]['settings'], true)['clients'];
        $uuid = null;
        $expiryTime = null;
        $total = null;
        $subId = null;
        
        foreach ($client_uuids as $client_uuid) {
            if ($client_uuid['email'] == $remark) {
                $uuid = $client_uuid['id'];
                $expiryTime = $client_uuid['expiryTime'];
                $total = $client_uuid['totalGB'];
                $subId = $client_uuid['subId'];
            }
        }

        if(!$uuid) {
            return json_encode(['status' => false, 'msg' => 'client not found'], 448);
        }

        $update_url = $this->base_url . '/panel/inbound/updateClient/' . $uuid;

        $settings = json_encode([
            "clients" => [[
                "id" => $uuid,
                "flow" => "",
                "email" => $remark,
                "limitIp" => 1,
                "totalGB" => $total + ($limit * pow(1024, 3)),
                "expiryTime" => $expiryTime,
                "enable" => true,
                "tgId" => "",
                "subId" => $subId
            ]]
        ]);
        
        $data = "id=$id&settings=$settings";
        
        $resp = $this->makeRequest($update_url, 'POST', $data);
        $decoded_resp = json_decode($resp, true);
        
        if(isset($decoded_resp['success']) && $decoded_resp['success'] == true){
            return json_encode(['status' => true, 'msg' => 'successful'], 448);
        } else {
            return json_encode(['status' => false, 'msg' => 'unsuccessful'], 448);
        }
    }
    
}
