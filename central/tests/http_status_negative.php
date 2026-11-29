<?php
declare(strict_types=1);
$base=rtrim((string)getenv('CENTRAL_BASE_URL'),'/');
$venue=new PDO((string)getenv('VENUE_DB_DSN'),(string)getenv('VENUE_DB_USERNAME'),(string)getenv('VENUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$i=$venue->query('SELECT installation_id,ed25519_public_key FROM central_installation_identity WHERE singleton_id=1')->fetch(PDO::FETCH_ASSOC);
$a=$venue->query('SELECT customer_id,approved_domain FROM central_installation_activation WHERE singleton_id=1')->fetch(PDO::FETCH_ASSOC);
$privateText=trim((string)(getenv('VENUE_INSTALLATION_PRIVATE_B64') ?: file_get_contents((string)getenv('TEST_LICENSE_PRIVATE_KEY'))));
$private=base64_decode(strtr($privateText,'-_','+/'),true);
$b64=static fn(string $raw):string=>rtrim(strtr(base64_encode($raw),'+/','-_'),'=');
function send(string $base,array $payload):array{
  $ch=curl_init($base.'/api/v1/installations/status');
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),CURLOPT_TIMEOUT=>8]);
  $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
  return [$status,is_string($body)?$body:''];
}
$nonce=$b64(random_bytes(32));$time=gmdate('Y-m-d\TH:i:s\Z');
$message=implode("\n",['HAFZATECH-INSTALL-CHECK-V1',$i['installation_id'],$a['customer_id'],$time,$nonce,'0']);
$payload=['installation_id'=>$i['installation_id'],'customer_id'=>$a['customer_id'],'request_time'=>$time,'nonce'=>$nonce,'known_revision'=>0,'signature'=>$b64(sodium_crypto_sign_detached($message,$private))];
[$status,$body]=send($base,$payload); if($status!==200){fwrite(STDERR,"valid request failed $status $body\n");exit(2);}
[$replay]=send($base,$payload); if($replay===200){fwrite(STDERR,"replay accepted\n");exit(3);}
$tampered=$payload;$tampered['signature']=$b64(random_bytes(64));[$tamper]=send($base,$tampered);if($tamper===200){fwrite(STDERR,"tampered signature accepted\n");exit(4);}
$wrongCustomerId='00000000-0000-4000-8000-000000000001';$wrongNonce=$b64(random_bytes(32));$wrongTime=gmdate('Y-m-d\TH:i:s\Z');
$customerMessage=implode("\n",['HAFZATECH-INSTALL-CHECK-V1',$i['installation_id'],$wrongCustomerId,$wrongTime,$wrongNonce,'0']);
$wrong=['installation_id'=>$i['installation_id'],'customer_id'=>$wrongCustomerId,'request_time'=>$wrongTime,'nonce'=>$wrongNonce,'known_revision'=>0,'signature'=>$b64(sodium_crypto_sign_detached($customerMessage,$private))];
[$wrongCustomer,$wrongCustomerBody]=send($base,$wrong);if($wrongCustomer===200){fwrite(STDERR,"wrong customer accepted\n");exit(5);}if(str_contains($wrongCustomerBody,'invalid_installation_proof')&&!str_contains($wrongCustomerBody,'customer')){fwrite(STDERR,"wrong customer rejected as signature failure only: $wrongCustomerBody\n");exit(51);}
$wrongInstallId='00000000-0000-4000-8000-000000000002';$installNonce=$b64(random_bytes(32));$installTime=gmdate('Y-m-d\TH:i:s\Z');
$installMessage=implode("\n",['HAFZATECH-INSTALL-CHECK-V1',$wrongInstallId,$a['customer_id'],$installTime,$installNonce,'0']);
$wrongInstall=['installation_id'=>$wrongInstallId,'customer_id'=>$a['customer_id'],'request_time'=>$installTime,'nonce'=>$installNonce,'known_revision'=>0,'signature'=>$b64(sodium_crypto_sign_detached($installMessage,$private))];
[$wrongInstallation,$wrongInstallBody]=send($base,$wrongInstall);if($wrongInstallation===200){fwrite(STDERR,"wrong installation accepted\n");exit(6);}if($wrongInstallation!==403){fwrite(STDERR,"wrong installation did not return 403: $wrongInstall $wrongInstallBody\n");exit(61);}
echo "PASS: HTTP status rejects replay, tampered signature, wrong customer and wrong installation\n";
