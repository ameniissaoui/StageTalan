<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpClient\HttpClient;
use Psr\Log\LoggerInterface;

#[Route('/chat')]
class ChatController extends AbstractController
{
    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    #[Route('/', name: 'app_chat_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('back/chat.html.twig', [
            'controller_name' => 'ChatController',
        ]);
    }

    #[Route('/send', name: 'app_chat_send', methods: ['POST'])]
    public function sendMessage(Request $request): JsonResponse
    {
        try {
            $content = json_decode($request->getContent(), true);
            
            if (!$content || !isset($content['message'])) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Message is required'
                ], 400);
            }

            $userMessage = trim($content['message']);
            
            if (empty($userMessage)) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Message cannot be empty'
                ], 400);
            }

            if (strlen($userMessage) > 3000) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Message too long'
                ], 400);
            }

            // Log the user message
            $this->logger->info('User message received', [
                'message' => $userMessage,
                'user_ip' => $request->getClientIp()
            ]);

            // Process the message with AI (you can integrate with OpenAI, Claude, etc.)
            $aiResponse = $this->processWithAI($userMessage);

            return new JsonResponse([
                'success' => true,
                'response' => $aiResponse,
                'timestamp' => (new \DateTime())->format('H:i')
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Chat error: ' . $e->getMessage());
            
            return new JsonResponse([
                'success' => false,
                'error' => 'An error occurred while processing your message'
            ], 500);
        }
    }

    #[Route('/history', name: 'app_chat_history', methods: ['GET'])]
    public function getChatHistory(Request $request): JsonResponse
    {
        // In a real application, you would fetch from database
        // For now, return empty history
        return new JsonResponse([
            'success' => true,
            'messages' => []
        ]);
    }

    #[Route('/clear', name: 'app_chat_clear', methods: ['POST'])]
    public function clearChat(Request $request): JsonResponse
    {
        try {
            // In a real application, you would clear user's chat history from database
            // For now, just return success
            
            $this->logger->info('Chat cleared', [
                'user_ip' => $request->getClientIp()
            ]);

            return new JsonResponse([
                'success' => true,
                'message' => 'Chat history cleared'
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Chat clear error: ' . $e->getMessage());
            
            return new JsonResponse([
                'success' => false,
                'error' => 'Failed to clear chat history'
            ], 500);
        }
    }

    private function processWithAI(string $message): string
    {
        // Option 1: Simple rule-based responses (for testing)
        $responses = $this->getSimpleResponses($message);
        if ($responses) {
            return $responses[array_rand($responses)];
        }

        // Option 2: Integrate with OpenAI API
        // return $this->callOpenAI($message);
        
        // Option 3: Integrate with Claude API
        // return $this->callClaude($message);

        // Default response
        return "I understand you're asking about: \"" . $message . "\". This is a demonstration response. In a production environment, this would be connected to an AI service like OpenAI GPT or Anthropic Claude to provide intelligent responses.";
    }

    private function getSimpleResponses(string $message): ?array
    {
        $message = strtolower($message);
        
        $responseMap = [
            'hello' => [
                'Hello! How can I assist you today?',
                'Hi there! What can I help you with?',
                'Hello! I\'m here to help. What\'s on your mind?'
            ],
            'how are you' => [
                'I\'m doing well, thank you for asking! How can I help you today?',
                'I\'m functioning perfectly and ready to assist you!',
                'All systems are running smoothly! What can I do for you?'
            ],
            'help' => [
                'I\'m here to help! You can ask me questions, request information, or have a conversation.',
                'I can assist you with various topics. What specific help do you need?',
                'Feel free to ask me anything - I\'m here to help!'
            ],
            'thank you' => [
                'You\'re welcome! Is there anything else I can help you with?',
                'My pleasure! Let me know if you need anything else.',
                'Happy to help! Feel free to ask if you have more questions.'
            ]
        ];

        foreach ($responseMap as $keyword => $responses) {
            if (strpos($message, $keyword) !== false) {
                return $responses;
            }
        }

        return null;
    }

    private function callOpenAI(string $message): string
    {
        try {
            $httpClient = HttpClient::create();
            
            $response = $httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $_ENV['OPENAI_API_KEY'],
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => 'gpt-3.5-turbo',
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'You are a helpful AI assistant. Provide helpful, accurate, and friendly responses.'
                        ],
                        [
                            'role' => 'user',
                            'content' => $message
                        ]
                    ],
                    'max_tokens' => 500,
                    'temperature' => 0.7
                ]
            ]);

            $data = $response->toArray();
            
            if (isset($data['choices'][0]['message']['content'])) {
                return trim($data['choices'][0]['message']['content']);
            }

            throw new \Exception('Invalid API response');

        } catch (\Exception $e) {
            $this->logger->error('OpenAI API error: ' . $e->getMessage());
            return 'I apologize, but I\'m having trouble processing your request right now. Please try again later.';
        }
    }

    private function callClaude(string $message): string
    {
        try {
            $httpClient = HttpClient::create();
            
            $response = $httpClient->request('POST', 'https://api.anthropic.com/v1/messages', [
                'headers' => [
                    'x-api-key' => $_ENV['ANTHROPIC_API_KEY'],
                    'Content-Type' => 'application/json',
                    'anthropic-version' => '2023-06-01'
                ],
                'json' => [
                    'model' => 'claude-3-sonnet-20240229',
                    'max_tokens' => 500,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $message
                        ]
                    ]
                ]
            ]);

            $data = $response->toArray();
            
            if (isset($data['content'][0]['text'])) {
                return trim($data['content'][0]['text']);
            }

            throw new \Exception('Invalid API response');

        } catch (\Exception $e) {
            $this->logger->error('Claude API error: ' . $e->getMessage());
            return 'I apologize, but I\'m having trouble processing your request right now. Please try again later.';
        }
    }
}