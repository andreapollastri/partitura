<?php

declare(strict_types=1);

namespace Partitura\Service\Upgrade;

/**
 * Code and configuration the next major of Symfony no longer takes, found by
 * pattern in the project's own files. The rules are those of the `UPGRADE-*.md`
 * files of Symfony that a pattern can tell without guessing.
 *
 * As with PHP it is a first pass: the deprecations the application logs on
 * the last minor of its branch are the list to empty before a major.
 */
class SymfonyScanner extends PhpScanner
{
    /**
     * Normalizers of the Serializer that became final in 7.0.
     */
    private const FINAL_NORMALIZERS = 'ConstraintViolationList|Custom|DataUri|DateInterval|DateTime|DateTimeZone|GetSetMethod|JsonSerializable|Object|Property';

    /**
     * Constraints a form or an entity most often gives an array of options.
     */
    private const CONSTRAINTS = 'NotBlank|NotNull|IsTrue|IsFalse|Length|Email|Regex|Range|Count|File|Image|Type|Url|Callback|UserPassword|NotCompromisedPassword|PasswordStrength|EqualTo|IdenticalTo|GreaterThan|GreaterThanOrEqual|LessThan|LessThanOrEqual|Positive|PositiveOrZero';

    public static function rules(): array
    {
        return [
            '7.0' => [
                'sf70-annotations' => ['level' => 'high', 'title' => 'Doctrine annotations in docblocks (support removed in 7.0)', 'fix' => 'Turn them into attributes: Rector does it (withAttributesSets(symfony: true, doctrine: true)).', 'comments' => true, 'pattern' => '/^\s*(?:\/\*\*|\*)\s*@(?:Route|Groups|SerializedName|MaxDepth|Ignore|DiscriminatorMap|Context|UniqueEntity|IsGranted|ParamConverter|Template|Security|Cache|(?:ORM|Assert)\\\\\w+)\b\s*(?:\(|$)/'],
                'sf70-required' => ['level' => 'high', 'title' => '@required on a setter (removed in 7.0)', 'fix' => 'Use the attribute #[Required] of Symfony\Contracts\Service\Attribute: without it the setter is no longer called.', 'comments' => true, 'pattern' => '/^\s*(?:\/\*\*|\*)\s*@required\b/'],
                'sf70-default-name' => ['level' => 'high', 'title' => 'Command::$defaultName and $defaultDescription (removed in 7.0)', 'fix' => 'Name the command with #[AsCommand(name: …, description: …)].', 'pattern' => '/\bstatic\s+(?:\??string\s+)?\$default(?:Name|Description)\b/'],
                'sf70-container-aware' => ['level' => 'high', 'title' => 'ContainerAwareInterface and ContainerAwareTrait (removed in 7.0)', 'fix' => 'Inject what the class needs; a service subscriber when it is many.', 'pattern' => '/\bContainerAware(?:Interface|Trait|Loader)\b/'],
                'sf70-message-handler' => ['level' => 'high', 'title' => 'MessageHandlerInterface and MessageSubscriberInterface (removed in 7.0)', 'fix' => 'Mark the handler with #[AsMessageHandler]: without it no message reaches it.', 'pattern' => '/\bMessage(?:Handler|Subscriber)Interface\b/'],
                'sf70-render-form' => ['level' => 'high', 'title' => 'AbstractController::renderForm() (removed in 7.0)', 'fix' => 'Call render() and give it the form itself, without createView().', 'pattern' => '/->\s*renderForm\s*\(/'],
                'sf70-value-resolver' => ['level' => 'high', 'title' => 'ArgumentValueResolverInterface (removed in 7.0)', 'fix' => 'Implement ValueResolverInterface: resolve() returns an empty list where supports() said no.', 'pattern' => '/\bArgumentValueResolverInterface\b/'],
                'sf70-master-request' => ['level' => 'high', 'title' => 'HttpKernelInterface::MASTER_REQUEST (removed in 7.0)', 'fix' => 'Use MAIN_REQUEST, isMainRequest(), getMainRequest().', 'pattern' => '/\bMASTER_REQUEST\b|\b(?:isMasterRequest|getMasterRequest)\s*\(/'],
                'sf70-doctrine-subscriber' => ['level' => 'high', 'title' => 'Doctrine event subscribers (removed in 7.0)', 'fix' => 'Use a listener, #[AsDoctrineListener] or #[AsEntityListener]: a subscriber is no longer called.', 'pattern' => '/\buse\s+Doctrine\\\\(?:Bundle\\\\DoctrineBundle\\\\EventSubscriber\\\\EventSubscriberInterface|Common\\\\EventSubscriber)\b/'],
                'sf70-content-type' => ['level' => 'high', 'title' => 'Request::getContentType() (removed in 7.0)', 'fix' => 'Call getContentTypeFormat().', 'pattern' => '/[rR]equest(?:\(\))?\s*->\s*getContentType\s*\(/'],
                'sf70-normalizers' => ['level' => 'high', 'title' => 'ContextAware and CacheableSupportsMethod interfaces of the Serializer (removed in 7.0)', 'fix' => 'Implement NormalizerInterface or DenormalizerInterface, with getSupportedTypes().', 'pattern' => '/\b(?:ContextAware(?:De)?Normalizer|CacheableSupportsMethod)Interface\b/'],
                'sf70-final-normalizer' => ['level' => 'high', 'title' => 'A class extending a normalizer that is final since 7.0', 'fix' => 'Decorate it: inject the normalizer and call it.', 'pattern' => '/\bextends\s+\\\\?(?:\w+\\\\)*(?:'.self::FINAL_NORMALIZERS.')Normalizer\b/'],
                'sf70-attach-part' => ['level' => 'high', 'title' => 'Email::attachPart() (removed in 7.0)', 'fix' => 'Call addPart().', 'pattern' => '/->\s*attachPart\s*\(/'],
                'sf70-moved-classes' => ['level' => 'high', 'title' => 'Classes that moved or left in 7.0: UriSigner and FileLinkFormatter of HttpKernel, RequestMatcher of HttpFoundation', 'fix' => 'UriSigner is in HttpFoundation, FileLinkFormatter in ErrorHandler; RequestMatcher gives way to ChainRequestMatcher.', 'pattern' => '/\bSymfony\\\\Component\\\\(?:HttpKernel\\\\(?:UriSigner|Debug\\\\FileLinkFormatter)|HttpFoundation\\\\(?:Expression)?RequestMatcher)\b(?!\\\\)/'],
                'sf70-templating' => ['level' => 'high', 'title' => 'The Templating component (removed in 7.0)', 'fix' => 'Use Twig.', 'pattern' => '/\bSymfony\\\\Component\\\\Templating\\\\/'],
                'sf70-nested-exceptions' => ['level' => 'high', 'title' => 'HandlerFailedException::getNestedExceptions() (removed in 7.0)', 'fix' => 'Call getWrappedExceptions().', 'pattern' => '/->\s*getNestedExceptions(?:OfClass)?\s*\(/'],
                'sf70-config' => ['level' => 'high', 'title' => 'Configuration options removed in 7.0', 'fix' => 'Drop enable_authenticator_manager and require_previous_session; enable_annotations is enable_attributes; csrf_token_generator is csrf_token_manager; twig.autoescape gives way to autoescape_service.', 'in' => ['yaml'], 'pattern' => '/^\s*(?:enable_authenticator_manager|enable_annotations|require_previous_session|csrf_token_generator|autoescape)\s*:/'],
                'sf70-route-annotation' => ['level' => 'high', 'title' => 'Routes imported with `type: annotation` (removed in 7.0)', 'fix' => 'Write `type: attribute`.', 'in' => ['yaml'], 'pattern' => '/\btype\s*:\s*[\'"]?annotation\b/'],
                'sf70-yaml-const' => ['level' => 'high', 'title' => 'The !php/const: tag with a colon (removed in 7.0)', 'fix' => 'Write `!php/const Name`.', 'in' => ['yaml'], 'pattern' => '/!php\/const:/'],
            ],
            '8.0' => [
                'sf80-xml-config' => ['level' => 'high', 'title' => 'Services or routes configured in XML (the format was removed in 8.0)', 'fix' => 'Convert the files to YAML or PHP, and what loads them (XmlFileLoader).', 'in' => ['xml', 'php'], 'pattern' => '/symfony\.com\/schema\/(?:dic\/services|routing)[\'"]|\b(?:DependencyInjection|Routing)\\\\Loader\\\\XmlFileLoader\b/'],
                'sf80-xml-routes' => ['level' => 'high', 'title' => 'The .xml routes of FrameworkBundle and WebProfilerBundle (removed in 8.0)', 'fix' => 'Import the .php file of the same name: profiler.php, wdt.php, errors.php, webhook.php.', 'in' => ['yaml', 'php'], 'pattern' => '/config\/routing\/(?:profiler|wdt|errors|webhook)\.xml/'],
                'sf80-request-get' => ['level' => 'high', 'title' => 'Request::get() (removed in 8.0)', 'fix' => 'Read where the value is: $request->query, ->request, or ->attributes.', 'pattern' => '/(?:\$(?:this->)?request|get(?:Current|Main|Parent)?Request\(\))\s*\??->\s*get\s*\(/'],
                'sf80-annotation-namespace' => ['level' => 'high', 'title' => 'The Annotation namespaces of Routing and Serializer (removed in 8.0)', 'fix' => 'Use Symfony\Component\Routing\Attribute and Symfony\Component\Serializer\Attribute.', 'pattern' => '/\bSymfony\\\\Component\\\\(?:Routing|Serializer)\\\\Annotation\b/'],
                'sf80-tagged' => ['level' => 'high', 'title' => '#[TaggedIterator] and #[TaggedLocator] (removed in 8.0)', 'fix' => 'Use #[AutowireIterator] and #[AutowireLocator].', 'pattern' => '/\bTagged(?:Iterator|Locator)\s*\(|\bAttribute\\\\Tagged(?:Iterator|Locator)\b/'],
                'sf80-tagged-yaml' => ['level' => 'high', 'title' => 'The !tagged tag (removed in 8.0)', 'fix' => 'Write !tagged_iterator.', 'in' => ['yaml'], 'pattern' => '/!tagged\s/'],
                'sf80-default-name' => ['level' => 'high', 'title' => 'Command::getDefaultName() and getDefaultDescription() (removed in 8.0)', 'fix' => 'Name the command with #[AsCommand], and read the attribute where the name is needed.', 'pattern' => '/\bgetDefault(?:Name|Description)\s*\(/'],
                'sf80-application-add' => ['level' => 'high', 'title' => 'Application::add() of the Console (removed in 8.0)', 'fix' => 'Call addCommand().', 'pattern' => '/\$(?:this->)?(?:app|application|console)\s*->\s*add\s*\(/'],
                'sf80-voter' => ['level' => 'high', 'title' => 'voteOnAttribute() without its $vote argument (part of the signature in 8.0)', 'fix' => 'Add `?Vote $vote = null` as the last parameter: PHP refuses the class without it.', 'pattern' => '/function\s+voteOnAttribute\s*\([^)]*TokenInterface\s+\$\w+\s*\)/'],
                'sf80-user-checker' => ['level' => 'high', 'title' => 'checkPostAuth() without its $token argument (part of the signature in 8.0)', 'fix' => 'Add `?TokenInterface $token = null` as the last parameter: PHP refuses the class without it.', 'pattern' => '/function\s+checkPostAuth\s*\(\s*\\\\?[\w\\\\]+\s+\$\w+\s*\)/'],
                'sf80-erase-credentials' => ['level' => 'medium', 'title' => 'eraseCredentials() (no longer called in 8.0)', 'fix' => 'Delete it when it is empty; when it clears something, clear it in __serialize(), so that the session never holds it.', 'pattern' => '/\bfunction\s+eraseCredentials\s*\(/'],
                'sf80-property-info' => ['level' => 'high', 'title' => 'The Type class of PropertyInfo (removed in 8.0)', 'fix' => 'Use Symfony\Component\TypeInfo\Type, with getType() where getTypes() was.', 'pattern' => '/\bSymfony\\\\Component\\\\PropertyInfo\\\\Type\b/'],
                'sf80-lazy-traits' => ['level' => 'high', 'title' => 'LazyGhostTrait and LazyProxyTrait (removed in 8.0)', 'fix' => 'Use the native lazy objects of PHP 8.4.', 'pattern' => '/\bLazy(?:Ghost|Proxy)Trait\b/'],
                'sf80-rate-limiter' => ['level' => 'high', 'title' => 'RateLimiterFactory as the type of an argument (its autowiring was removed in 8.0)', 'fix' => 'Type it RateLimiterFactoryInterface.', 'pattern' => '/\bRateLimiterFactory\s+\$/'],
                'sf80-name-converter' => ['level' => 'high', 'title' => 'NameConverterInterface and AdvancedNameConverterInterface (one interface, with new arguments, in 8.0)', 'fix' => 'Implement NameConverterInterface with `?string $class = null, ?string $format = null, array $context = []` on both methods.', 'pattern' => '/\bimplements\b[^{]*\b(?:Advanced)?NameConverterInterface\b/'],
                'sf80-constraint-options' => ['level' => 'high', 'title' => 'Constraints given an array of options (removed in 8.0)', 'fix' => 'Name the arguments: new Length(min: 3). Rector does it.', 'pattern' => '/(?:\bnew\s+(?:Assert\\\\)?|#\[(?:Assert\\\\)?|\bAssert\\\\)(?:'.self::CONSTRAINTS.')\(\s*\[\s*(?:$|[\'"][a-z]\w*[\'"]\s*=>)/'],
                'sf80-constraint-class' => ['level' => 'high', 'title' => 'getDefaultOption() and getRequiredOptions() of a constraint (removed in 8.0)', 'fix' => 'Take the options as arguments of the constructor of the constraint.', 'pattern' => '/\bfunction\s+get(?:DefaultOption|RequiredOptions)\s*\(/'],
                'sf80-config-builders' => ['level' => 'high', 'title' => 'Fluent configuration in PHP (removed in 8.0)', 'fix' => 'Return the values: `return App::config([…]);`, or `return new AcmeConfig([…]);`.', 'pattern' => '/^\s*return\s+(?:static\s+)?(?:function|fn)\s*\([^)]*\b(?!Container)\w+Config\s+\$/'],
                'sf80-config' => ['level' => 'high', 'title' => 'Configuration options removed in 8.0', 'fix' => 'hide_user_not_found is expose_security_errors; sid_length, sid_bits_per_character, and base_template_class have no replacement.', 'in' => ['yaml'], 'pattern' => '/^\s*(?:hide_user_not_found|sid_length|sid_bits_per_character|base_template_class)\s*:/'],
                'sf80-workflow-event' => ['level' => 'high', 'title' => 'getWorkflow() on the events of a workflow (removed in 8.0)', 'fix' => 'Inject the workflow; getWorkflowName() still answers.', 'pattern' => '/\$\w*[eE]vent\s*->\s*getWorkflow\s*\(/'],
                'sf80-nested-options' => ['level' => 'high', 'title' => 'Nested options defined with setDefault() (removed in 8.0)', 'fix' => 'Use setOptions().', 'pattern' => '/->\s*setDefault\s*\([^,]+,\s*(?:static\s+)?(?:function|fn)\s*\(\s*OptionsResolver\b/'],
                'sf80-emoji' => ['level' => 'high', 'title' => 'EmojiTransliterator of Intl (moved in 8.0)', 'fix' => 'Use Symfony\Component\Emoji\EmojiTransliterator, of symfony/emoji.', 'pattern' => '/\bIntl\\\\Transliterator\\\\EmojiTransliterator\b/'],
                'sf80-url-protocol' => ['level' => 'low', 'title' => 'UrlType without default_protocol (null since 8.0, it was http)', 'fix' => 'Say it: `default_protocol` set to https, or to null with the constraint Url on the field.', 'pattern' => '/\bUrlType::class\b(?!.*default_protocol)/'],
            ],
        ];
    }
}
